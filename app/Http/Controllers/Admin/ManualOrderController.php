<?php

namespace App\Http\Controllers\Admin;

use App\Access\CustomerPhone;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DeliveryDistrict;
use App\Models\GeneralSetting;
use App\Models\Order;
use App\Models\OrderDetails;
use App\Models\OrderStatus;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipping;
use App\Services\CourierDispatchService;
use App\Services\InventoryService;
use App\Services\OrderPaymentService;
use App\Services\OrderReceipt;
use App\Support\DeliveryLocation;
use App\Support\OrderTotals;
use App\Support\ShortName;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManualOrderController extends Controller
{
    private array $sources = ['facebook', 'whatsapp', 'phone', 'walk-in', 'manual', 'other'];
    private array $methods = ['bkash', 'nagad', 'rocket', 'cash', 'bank_transfer', 'other'];

    public function index(Request $request)
    {
        $orders = Order::with(['payment', 'shipping', 'status', 'creator'])
            ->where('is_manual_order', 1)
            ->when($request->filled('source'), fn ($q) => $q->where('order_source', $request->source))
            ->when($request->filled('payment_method'), fn ($q) => $q->where('payment_method', $request->payment_method))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->payment_status))
            ->when($request->filled('order_status'), fn ($q) => $q->where('order_status', $request->order_status))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date_to))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $statuses = OrderStatus::orderBy('id')->get();

        return view('backEnd.manual_orders.index', [
            'orders' => $orders,
            'statuses' => $statuses,
            'sources' => $this->sources,
            'methods' => $this->methods,
        ]);
    }

    public function create()
    {
        return view('backEnd.manual_orders.create', $this->formData());
    }

    public function edit(Order $order)
    {
        $this->ensureManual($order);

        if ((int) $order->order_status === InventoryService::CANCEL_STATUS) {
            Toastr::warning('Cancelled manual orders are read-only.', 'Cannot Edit');
            return redirect()->route('admin.manual_orders.show', $order);
        }

        $order->load(['orderdetails', 'shipping', 'payment']);

        return view('backEnd.manual_orders.edit', $this->formData($order));
    }

    public function store(Request $request)
    {
        // Picking a customer fills the form with their number; staff who may not see it send the stars back.
        $customerPhone = Customer::whereKey((int) $request->input('customer_id'))->first()?->contactPhone();
        if ($customerPhone !== null && $request->input('customer_phone') === CustomerPhone::mask($customerPhone)) {
            CustomerPhone::keepSaved($request, 'customer_phone', $customerPhone);
        }

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['required', 'string', 'max:155'],
            'customer_phone' => ['required', 'string', 'max:55'],
            'customer_email' => ['nullable', 'email', 'max:155'],
            'customer_address' => ['required', 'string', 'max:1000'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'thana_id' => ['required', 'integer', 'exists:thanas,id'],
            'post_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'order_source' => ['required', 'in:' . implode(',', $this->sources)],
            'order_purpose' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Support\OrderPurpose::LABELS))],
            'payment_method' => ['required', 'in:' . implode(',', $this->methods)],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'delivery_charge' => ['nullable', ...OrderTotals::DELIVERY_CHARGE_RULES],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.name' => ['required_without:items.*.product_id', 'nullable', 'string', 'max:255'],
            'items.*.invoice_name' => ['nullable', 'string', 'max:' . ShortName::max()],
            'items.*.variant' => ['nullable', 'string', 'max:155'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'update_customer' => ['nullable', 'boolean'],
            'save_as_customer' => ['nullable', 'boolean'],
            'parcel_weight_kg' => $this->weightRules(),
        ]);

        $this->validateThana($validated);

        try {
            $order = DB::transaction(function () use ($validated) {
                $validated['customer_id'] = $this->resolveCustomer($validated);
                $items = $this->normalizeItems($validated['items']);
                $subtotal = collect($items)->sum('gross');
                $itemDiscount = collect($items)->sum('discount');
                $orderDiscount = min((float) ($validated['order_discount'] ?? 0), max(0, $subtotal - $itemDiscount));
                $delivery = $this->deliveryCharge($validated);
                $grandTotal = OrderTotals::grandTotal($subtotal, $itemDiscount, $orderDiscount, $delivery);
                if (($validated['order_purpose'] ?? 'sale') !== 'sale' && $grandTotal > 0) {
                    throw ValidationException::withMessages(['order_purpose' => 'A non-sale purpose requires a zero-total order.']);
                }
                $paid = (float) ($validated['paid_amount'] ?? 0);
                if (\App\Support\OrderPurpose::isNonSale($validated['order_purpose'] ?? 'sale') && $paid > 0) {
                    throw ValidationException::withMessages(['paid_amount' => 'No customer payment is expected for a giveaway or replacement.']);
                }
                if ($paid > $grandTotal) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Paid amount cannot be greater than the grand total.',
                    ]);
                }
                $due = max(0, $grandTotal - $paid);
                $paymentStatus = OrderPaymentService::statusFromAmounts($paid, $grandTotal);

                $stockLines = collect($items)
                    ->filter(fn ($item) => !empty($item['product_id']))
                    ->map(fn ($item) => [
                        'product_id' => (int) $item['product_id'],
                        'qty' => (int) $item['qty'],
                        'name' => $item['name'],
                    ]);

                InventoryService::assertAvailable($stockLines);

                $invoice = $this->nextInvoiceNumber();
                $customerId = $validated['customer_id'] ?? null;

                $order = Order::create([
                    'is_manual_order' => 1,
                    'order_purpose' => $validated['order_purpose'] ?? 'sale',
                    'invoice_id' => $invoice,
                    'invoice_number' => $invoice,
                    'amount' => (int) round($grandTotal),
                    'discount' => (int) round($itemDiscount + $orderDiscount),
                    'order_discount' => $orderDiscount,
                    'shipping_charge' => (int) round($delivery),
                    'customer_id' => $customerId,
                    'manual_customer_name' => $validated['customer_name'],
                    'manual_customer_phone' => $validated['customer_phone'],
                    'manual_customer_email' => $validated['customer_email'] ?? null,
                    'manual_customer_address' => $validated['customer_address'],
                    'order_status' => 1,
                    'order_source' => $validated['order_source'],
                    'payment_method' => $validated['payment_method'],
                    'transaction_id' => $validated['transaction_id'] ?? null,
                    'payment_status' => $paymentStatus,
                    'paid_amount' => $paid,
                    'due_amount' => $due,
                    'note' => $validated['notes'] ?? null,
                    'order_note' => $validated['notes'] ?? null,
                    'created_by' => Auth::guard('admin')->id(),
                    'public_token' => $this->uniquePublicToken(),
                ] + $this->weightColumn($validated));

                foreach ($items as $item) {
                    OrderDetails::create([
                        'order_id' => $order->id,
                        'product_id' => $item['product_id'],
                        'product_name' => $item['name'],
                        'invoice_name' => $item['invoice_name'],
                        'manual_variant' => $item['variant'],
                        'is_manual_item' => empty($item['product_id']),
                        'purchase_price' => $item['purchase_price'],
                        'sale_price' => (int) round($item['unit_price']),
                        'product_discount' => (int) round($item['discount']),
                        'line_discount' => $item['discount'],
                        'line_total' => $item['line_total'],
                        'qty' => $item['qty'],
                    ]);
                }

                Shipping::create([
                    'order_id' => $order->id,
                    'customer_id' => $customerId,
                    'name' => $validated['customer_name'],
                    'phone' => $validated['customer_phone'],
                    'address' => $validated['customer_address'],
                    'division_id' => DeliveryLocation::divisionIdForDistrict((int) $validated['district_id']),
                    'district_id' => (int) $validated['district_id'],
                    'thana_id' => (int) $validated['thana_id'],
                    'upazila_id' => (int) $validated['thana_id'],
                    'post_code' => $validated['post_code'] ?? null,
                    'area' => DeliveryLocation::shippingLabel((int) $validated['district_id'], (int) $validated['thana_id']),
                ]);

                OrderPaymentService::upsertPayment(
                    $order,
                    $customerId,
                    $paid,
                    $validated['payment_method'],
                    $validated['transaction_id'] ?? null,
                    $validated['customer_phone']
                );

                InventoryService::reserveForOrder($order, strict: true);

                return $order;
            });
        } catch (InsufficientStockException $e) {
            return back()
                ->withInput()
                ->withErrors(['stock' => $e->validationMessage()]);
        }

        Toastr::success('Manual order created successfully.', 'Success');
        return redirect()->route('admin.manual_orders.show', $order);
    }

    public function update(Request $request, Order $order)
    {
        $this->ensureManual($order);
        CustomerPhone::keepSaved($request, 'customer_phone', $order->manual_customer_phone);
        $this->keepWhatNeedsAnotherPermission($request, $order);
        $validated = $this->validateOrder($request, true);
        $this->validateThana($validated);

        try {
            $order = DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $this->ensureManual($lockedOrder);

                if ((int) $lockedOrder->order_status === InventoryService::CANCEL_STATUS) {
                    throw ValidationException::withMessages([
                        'order_status' => 'Cancelled manual orders are read-only.',
                    ]);
                }

                $validated['customer_id'] = $this->resolveCustomer($validated);
                $validated['delivery_charge'] ??= $lockedOrder->shipping_charge;
                $items = $this->normalizeItems($validated['items']);
                $totals = $this->calculateTotals($items, $validated, $lockedOrder->order_purpose ?: 'sale');
                if (($lockedOrder->order_purpose ?: 'sale') !== 'sale' && $totals['grand_total'] > 0) {
                    throw ValidationException::withMessages(['order_purpose' => 'A non-sale order must keep a zero total. Reclassify it as a sale before changing its price.']);
                }
                $targetStatus = (int) $validated['order_status'];
                $adminId = Auth::guard('admin')->id();

                InventoryService::reconcileOrderStock(
                    $lockedOrder,
                    collect($items)->map(fn ($item) => [
                        'product_id' => $item['product_id'],
                        'qty' => $item['qty'],
                        'name' => $item['name'],
                    ]),
                    $targetStatus,
                    strict: true,
                    adminId: $adminId
                );

                $customerId = $validated['customer_id'] ?? null;

                OrderDetails::where('order_id', $lockedOrder->id)->delete();
                $this->storeOrderDetails($lockedOrder, $items);

                $lockedOrder->fill([
                    'amount' => (int) round($totals['grand_total']),
                    'discount' => (int) round($totals['item_discount'] + $totals['order_discount']),
                    'order_discount' => $totals['order_discount'],
                    'shipping_charge' => (int) round($totals['delivery']),
                    'customer_id' => $customerId,
                    'manual_customer_name' => $validated['customer_name'],
                    'manual_customer_phone' => $validated['customer_phone'],
                    'manual_customer_email' => $validated['customer_email'] ?? null,
                    'manual_customer_address' => $validated['customer_address'],
                    'order_status' => $targetStatus,
                    'order_source' => $validated['order_source'],
                    'payment_method' => $validated['payment_method'],
                    'transaction_id' => $validated['transaction_id'] ?? null,
                    'payment_status' => $totals['payment_status'],
                    'paid_amount' => $totals['paid'],
                    'due_amount' => $totals['due'],
                    'note' => $validated['notes'] ?? null,
                    'order_note' => $validated['notes'] ?? null,
                    'updated_by' => $adminId,
                ] + $this->weightColumn($validated))->save();

                Shipping::updateOrCreate(
                    ['order_id' => $lockedOrder->id],
                    [
                        'customer_id' => $customerId,
                        'name' => $validated['customer_name'],
                        'phone' => $validated['customer_phone'],
                        'address' => $validated['customer_address'],
                        'division_id' => DeliveryLocation::divisionIdForDistrict((int) $validated['district_id']),
                        'district_id' => (int) $validated['district_id'],
                        'thana_id' => (int) $validated['thana_id'],
                        'upazila_id' => (int) $validated['thana_id'],
                        'post_code' => $validated['post_code'] ?? null,
                        'area' => DeliveryLocation::shippingLabel((int) $validated['district_id'], (int) $validated['thana_id']),
                    ]
                );

                OrderPaymentService::upsertPayment(
                    $lockedOrder,
                    $customerId,
                    $totals['paid'],
                    $validated['payment_method'],
                    $validated['transaction_id'] ?? null,
                    $validated['customer_phone']
                );

                return $lockedOrder->refresh();
            });
        } catch (InsufficientStockException $e) {
            return back()
                ->withInput()
                ->withErrors(['stock' => $e->validationMessage()]);
        }

        Toastr::success('Manual order updated successfully.', 'Success');
        return redirect()->route('admin.manual_orders.show', $order);
    }

    public function show(Order $order, OrderReceipt $receipt)
    {
        $this->ensureManual($order);

        return view('backEnd.receipts.invoice', $receipt->data($order));
    }

    public function print(Order $order, OrderReceipt $receipt)
    {
        $this->ensureManual($order);

        return view('backEnd.receipts.standalone', $receipt->data($order));
    }

    public function download(Order $order, OrderReceipt $receipt)
    {
        $this->ensureManual($order);

        return $receipt->download($order);
    }

    public function cancel(Order $order)
    {
        $this->ensureManual($order);

        $alreadyCancelled = DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureManual($lockedOrder);

            if ((int) $lockedOrder->order_status === InventoryService::CANCEL_STATUS) {
                return true;
            }

            InventoryService::reconcileOrderStock(
                $lockedOrder,
                $lockedOrder->orderdetails()->get(['product_id', 'qty', 'product_name'])->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'qty' => $item->qty,
                    'name' => $item->product_name,
                ]),
                InventoryService::CANCEL_STATUS,
                strict: true,
                adminId: Auth::guard('admin')->id()
            );

            $lockedOrder->order_status = InventoryService::CANCEL_STATUS;
            $lockedOrder->updated_by = Auth::guard('admin')->id();
            $lockedOrder->save();

            return false;
        });

        if ($alreadyCancelled) {
            Toastr::info('Manual order is already cancelled.', 'Info');
            return back();
        }

        Toastr::success('Manual order cancelled and stock released safely.', 'Success');
        return back();
    }

    public function verify(string $token)
    {
        $order = Order::where('public_token', $token)
            ->where('is_manual_order', 1)
            ->with(['payment', 'shipping'])
            ->firstOrFail();

        $generalsetting = GeneralSetting::where('status', 1)->first();
        $paymentState = OrderPaymentService::state($order);

        return view('frontEnd.layouts.invoice_verify', compact('order', 'generalsetting', 'paymentState'));
    }

    private function normalizeItems(array $rows): array
    {
        $items = [];
        $productIds = collect($rows)
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();
        $products = Product::whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($rows as $row) {
            $product = !empty($row['product_id'])
                ? $products->get((int) $row['product_id'])
                : null;

            $qty = (int) $row['qty'];
            $unitPrice = (float) $row['unit_price'];
            $gross = OrderTotals::lineSubtotal($unitPrice, $qty);
            $discount = (float) ($row['discount'] ?? 0);
            if ($discount > $gross) {
                throw ValidationException::withMessages([
                    'items' => 'An item discount cannot be greater than that item\'s total price.',
                ]);
            }

            $items[] = [
                'product_id' => $product?->id,
                'name' => $product?->name ?: trim((string) $row['name']),
                // Name printed on the receipt for this order only; empty = the product's short name.
                'invoice_name' => trim((string) ($row['invoice_name'] ?? '')) ?: null,
                'variant' => trim((string) ($row['variant'] ?? '')) ?: ($product?->weight?->name),
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'purchase_price' => (int) round($product?->purchase_price ?? 0),
                'discount' => $discount,
                'gross' => $gross,
                'line_total' => OrderTotals::lineTotal($gross, $discount),
            ];
        }

        return $items;
    }

    /** Parcel weight in kg, typed by the admin (optional here; Steadfast sending may require it). */
    private function weightRules(): array
    {
        return ['nullable', 'string', 'max:10', function ($attribute, $value, $fail) {
            if (filled($value) && ($error = CourierDispatchService::weightError($value))) {
                $fail($error);
            }
        }];
    }

    /** ['parcel_weight_kg' => …] once the column exists; an empty field clears the weight. */
    /**
     * Status, payment and delivery area have their own permissions, as on website orders.
     * Without one the saved value stays; the form shows those fields locked.
     */
    private function keepWhatNeedsAnotherPermission(Request $request, Order $order): void
    {
        $user = Auth::guard('admin')->user();
        if (! $user->can('orders.change_status')) {
            $request->merge(['order_status' => $order->order_status]);
        }
        if (! $user->can('orders.edit_payment')) {
            $payment = OrderPaymentService::state($order);
            $request->merge([
                'paid_amount' => $payment['paid'],
                'payment_method' => $payment['method'] ?? $order->payment_method,
                'transaction_id' => $payment['transaction_id'] ?? $order->transaction_id,
            ]);
        }
        // An old order without an area still needs one before it can be saved.
        if (! $user->can('orders.edit_delivery') && ($saved = $order->shipping) && $saved->district_id && $saved->thana_id) {
            $request->merge($saved->only(['district_id', 'thana_id', 'post_code']));
        }
    }

    private function weightColumn(array $validated): array
    {
        if (!CourierDispatchService::hasWeightColumn()) {
            return [];
        }

        return ['parcel_weight_kg' => CourierDispatchService::parseWeight($validated['parcel_weight_kg'] ?? null)];
    }

    private function validateOrder(Request $request, bool $updating = false): array
    {
        $rules = [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['required', 'string', 'max:155'],
            'customer_phone' => ['required', 'string', 'max:55'],
            'customer_email' => ['nullable', 'email', 'max:155'],
            'customer_address' => ['required', 'string', 'max:1000'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'thana_id' => ['required', 'integer', 'exists:thanas,id'],
            'post_code' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'order_source' => ['required', 'in:' . implode(',', $this->sources)],
            'payment_method' => ['required', 'in:' . implode(',', $this->methods)],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'delivery_charge' => ['nullable', ...OrderTotals::DELIVERY_CHARGE_RULES],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.name' => ['required_without:items.*.product_id', 'nullable', 'string', 'max:255'],
            'items.*.invoice_name' => ['nullable', 'string', 'max:' . ShortName::max()],
            'items.*.variant' => ['nullable', 'string', 'max:155'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'update_customer' => ['nullable', 'boolean'],
            'save_as_customer' => ['nullable', 'boolean'],
            'parcel_weight_kg' => $this->weightRules(),
        ];

        if ($updating) {
            $rules['order_status'] = ['required', 'integer', 'exists:order_statuses,id'];
        }

        return $request->validate($rules);
    }

    /**
     * The admin-entered delivery charge (it may be negotiated down, or set per courier
     * parcel). The thana's rate applies only when the field was left blank.
     */
    private function deliveryCharge(array $validated): float
    {
        $entered = $validated['delivery_charge'] ?? null;

        return ($entered === null || $entered === '')
            ? round(DeliveryLocation::chargeForThanaId((int) $validated['thana_id']))
            : (float) $entered;
    }

    private function calculateTotals(array $items, array $validated, string $purpose): array
    {
        $subtotal = (float) collect($items)->sum('gross');
        $itemDiscount = (float) collect($items)->sum('discount');
        $maximumOrderDiscount = max(0, $subtotal - $itemDiscount);
        $orderDiscount = (float) ($validated['order_discount'] ?? 0);

        if ($orderDiscount > $maximumOrderDiscount) {
            throw ValidationException::withMessages([
                'order_discount' => 'Order discount cannot be greater than the order subtotal after item discounts.',
            ]);
        }

        $delivery = $this->deliveryCharge($validated);
        $grandTotal = OrderTotals::grandTotal($subtotal, $itemDiscount, $orderDiscount, $delivery);
        $paid = (float) ($validated['paid_amount'] ?? 0);

        if (\App\Support\OrderPurpose::isNonSale($purpose) && $paid > 0) {
            throw ValidationException::withMessages(['paid_amount' => 'No customer payment is expected for a giveaway or replacement.']);
        }

        if ($paid > $grandTotal) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Paid amount cannot be greater than the grand total.',
            ]);
        }

        return [
            'subtotal' => $subtotal,
            'item_discount' => $itemDiscount,
            'order_discount' => $orderDiscount,
            'delivery' => $delivery,
            'grand_total' => $grandTotal,
            'paid' => $paid,
            'due' => max(0, $grandTotal - $paid),
            'payment_status' => OrderPaymentService::statusFromAmounts($paid, $grandTotal),
        ];
    }

    private function storeOrderDetails(Order $order, array $items): void
    {
        foreach ($items as $item) {
            OrderDetails::create([
                'order_id' => $order->id,
                'product_id' => $item['product_id'],
                'product_name' => $item['name'],
                'invoice_name' => $item['invoice_name'],
                'manual_variant' => $item['variant'],
                'is_manual_item' => empty($item['product_id']),
                'purchase_price' => $item['purchase_price'],
                'sale_price' => (int) round($item['unit_price']),
                'product_discount' => (int) round($item['discount']),
                'line_discount' => $item['discount'],
                'line_total' => $item['line_total'],
                'qty' => $item['qty'],
            ]);
        }
    }

    private function formData(?Order $order = null): array
    {
        $products = Product::with('weight')
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'short_name', 'new_price', 'old_price', 'stock', 'purchase_price', 'weight_id']);

        $existingQuantities = $order
            ? $order->orderdetails->whereNotNull('product_id')->groupBy('product_id')->map->sum('qty')
            : collect();

        $products->each(function ($product) use ($existingQuantities) {
            $product->editable_stock = (int) $product->stock + (int) ($existingQuantities[$product->id] ?? 0);
            $product->receipt_name = ShortName::forLine($product, $product->name);
        });

        $initialItems = $order
            ? $order->orderdetails->map(fn ($item) => [
                'product_id' => $item->product_id,
                'name' => $item->product_name,
                'invoice_name' => $item->display_name,
                'variant' => $item->manual_variant,
                'qty' => (int) $item->qty,
                'unit_price' => (float) $item->sale_price,
                'discount' => (float) ($item->line_discount ?? $item->product_discount ?? 0),
            ])->values()->all()
            : [['qty' => 1, 'unit_price' => 0, 'discount' => 0]];

        $selectedDistrictId = $order ? optional($order->shipping)->district_id : null;
        $selectedThanaId = $order ? optional($order->shipping)->thana_id : null;

        // Customers are searched on demand (customers.search); only the linked one is pre-loaded.
        $selectedCustomerId = old('customer_id', $order?->customer_id);
        $selectedCustomer = $selectedCustomerId
            ? Customer::with(['district:id,name', 'thana:id,name,name_bn'])->find($selectedCustomerId)
            : null;

        return [
            'order' => $order,
            'products' => $products,
            'selectedCustomer' => $selectedCustomer,
            'districts' => DeliveryDistrict::active()->ordered()->get(['id', 'name']),
            'statuses' => OrderStatus::where('status', 1)->orderBy('id')->get(),
            'sources' => $this->sources,
            'methods' => $this->methods,
            'initialItems' => $initialItems,
            'selectedDistrictId' => $selectedDistrictId,
            'selectedThanaId' => $selectedThanaId,
            'paymentState' => $order ? OrderPaymentService::state($order) : null,
        ];
    }

    /**
     * The customer this order belongs to. With "Also update this customer's saved details" the
     * order's details are copied back to the customer (a registered customer keeps the phone and
     * email they log in with). With "Save as new customer" and no customer picked, a manual
     * customer is created from the order's details. The order keeps its own snapshot either way.
     */
    private function resolveCustomer(array $validated): ?int
    {
        $details = [
            'name' => $validated['customer_name'],
            'phone' => $validated['customer_phone'],
            'email' => ($validated['customer_email'] ?? null) && mb_strlen($validated['customer_email']) <= 55
                ? $validated['customer_email'] : null,
            'address' => mb_substr($validated['customer_address'], 0, 255),
            'district_id' => (int) $validated['district_id'],
            'thana_id' => (int) $validated['thana_id'],
            'post_code' => $validated['post_code'] ?? null,
        ];

        if (! empty($validated['customer_id'])) {
            if (! empty($validated['update_customer'])) {
                $customer = Customer::lockForUpdate()->findOrFail($validated['customer_id']);
                $customer->fill($customer->isManual() ? $details : collect($details)->except(['phone', 'email'])->all());
                $customer->save();
            }

            return (int) $validated['customer_id'];
        }

        if (! empty($validated['save_as_customer'])) {
            $customer = new Customer($details);
            $customer->source = Customer::SOURCE_MANUAL;
            $customer->status = 'active';
            $customer->slug = Str::slug($details['name']) . '-' . Str::lower(Str::random(6));
            $customer->save();

            return $customer->id;
        }

        return null;
    }

    private function validateThana(array $validated): void
    {
        if (! DeliveryLocation::validateDistrictThana((int) $validated['district_id'], (int) $validated['thana_id'])) {
            throw ValidationException::withMessages([
                'thana_id' => 'The selected Thana does not belong to the selected district.',
            ]);
        }
    }


    private function nextInvoiceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "BG-{$year}-";
        $latest = Order::where('invoice_id', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('invoice_id');

        $next = $latest && preg_match('/^BG-' . $year . '-(\d+)$/', $latest, $m)
            ? ((int) $m[1]) + 1
            : 1;

        return $prefix . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    private function uniquePublicToken(): string
    {
        do {
            $token = Str::random(48);
        } while (Order::where('public_token', $token)->exists());

        return $token;
    }

    private function ensureManual(Order $order): void
    {
        abort_unless((bool) $order->is_manual_order, 404);
    }
}
