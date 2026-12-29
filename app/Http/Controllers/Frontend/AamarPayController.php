<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Shipping;
use App\Models\Customer;
use App\Models\DigitalDownload;
use App\Services\FacebookCapiService;
use App\Services\GatewayPayment;
use App\Support\OrderLink;
use Session;
use Toastr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class AamarPayController extends Controller
{
    private $store_id;
    private $signature_key;
    private $base_url;
    private bool $enabled = false;
    protected $facebookCapiService;

    public function __construct(FacebookCapiService $facebookCapiService)
    {
        $this->facebookCapiService = $facebookCapiService;
        $aamarpay_gateway = PaymentGateway::where(['status' => 1, 'type' => 'aamarpay'])->first();

        // No silent fallback to aamarPay's public sandbox account: a switched-off gateway takes no payments.
        if ($aamarpay_gateway && $aamarpay_gateway->app_key && $aamarpay_gateway->app_secret) {
            $this->enabled = true;
            $this->store_id = $aamarpay_gateway->app_key; // store_id is stored in app_key field
            $this->signature_key = $aamarpay_gateway->app_secret; // signature_key is stored in app_secret field
            $this->base_url = $aamarpay_gateway->base_url ?? 'https://sandbox.aamarpay.com/jsonpost.php';
        }
    }

    /**
     * Ask aamarPay's own server whether this transaction was paid. The browser callback is never
     * trusted on its own — anyone can open /aamarpay/success with made-up "Successful" values.
     *
     * @return array{amount: float, trx_id: string}|null
     */
    private function verifiedPayment(Order $order, string $merTxnId): ?array
    {
        // tran_id is "ORD{order id}_{random}" (see checkout), which ties the transaction to this order.
        if (! $this->enabled || ! str_starts_with($merTxnId, 'ORD' . $order->id . '_')) {
            return null;
        }

        $host = parse_url((string) $this->base_url, PHP_URL_HOST) ?: 'secure.aamarpay.com';

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(20)->get("https://{$host}/api/v1/trxcheck/request.php", [
                'request_id'    => $merTxnId,
                'store_id'      => $this->store_id,
                'signature_key' => $this->signature_key,
                'type'          => 'json',
            ]);
            $data = $response->json();
        } catch (\Throwable $e) {
            Log::error('aamarPay verification request failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return null;
        }

        $amount = (float) ($data['amount_original'] ?? $data['amount'] ?? 0);
        $ok = is_array($data)
            && strtolower((string) ($data['pay_status'] ?? '')) === 'successful'
            && (string) ($data['mer_txnid'] ?? '') === $merTxnId
            && $amount > 0;

        if (! $ok) {
            Log::warning('aamarPay payment not confirmed by aamarPay', ['order_id' => $order->id, 'mer_txnid' => $merTxnId, 'response' => $data]);

            return null;
        }

        return ['amount' => $amount, 'trx_id' => (string) ($data['pg_txnid'] ?? $data['bank_trxid'] ?? $merTxnId)];
    }

    /** The order a browser came back for, only when it proves it: our key in opt_b, or the session that started the payment. */
    private function returningOrder(Request $request): ?Order
    {
        $order = Order::find((int) ($request->opt_a ?? Session::get('aamarpay_order_id')));
        $proved = $order && ((is_string($request->opt_b) && hash_equals(OrderLink::key($order->id), $request->opt_b))
            || (int) Session::get('aamarpay_order_id') === $order->id);

        return $proved ? $order : null;
    }

    private function backTo(?Order $order)
    {
        Session::forget(['aamarpay_tran_id', 'aamarpay_order_id']);

        return redirect($order ? OrderLink::url($order) : route('customer.order_track'));
    }

    /**
     * Initiate payment with aamarPay
     */
    public function checkout(Request $request, $order_id = null)
    {
        $orderId = $order_id ?? $request->order_id;

        if(!$orderId){
            return redirect()->back()->with('error', 'Order ID missing for aamarPay.');
        }

        if (! $this->enabled) {
            Toastr::error('aamarPay payment is not available right now.', 'Error!');
            return redirect()->back();
        }

        $order = Order::findOrFail($orderId);
        $shipping = Shipping::where('order_id', $order->id)->first();

        // Get customer details
        $customer = $order->customer;
        $fullName = $shipping->name ?? ($customer->name ?? 'Customer');
        $email = $customer->email ?? 'customer@example.com';
        $phone = $shipping->phone ?? ($customer->phone ?? '01700000000');

        if (GatewayPayment::isPaid($order)) {
            return redirect(OrderLink::url($order));
        }
        $amount = GatewayPayment::amountToPay($order);

        Log::info("aamarPay checkout for order {$order->id} with amount={$amount}");

        // Generate unique transaction ID (max 32 characters)
        $tran_id = 'ORD' . $order->id . '_' . Str::random(8);
        $tran_id = substr($tran_id, 0, 32); // Ensure max 32 chars

        // Base URL for callbacks – বর্তমান সাইটের URL ব্যবহার করলে APP_URL ভুল থাকলেও ক্যালব্যাক ঠিক যাবে
        $baseUrl = rtrim(env('APP_URL') ?: request()->getSchemeAndHttpHost(), '/');

        $successUrl = $baseUrl . '/aamarpay/success';
        $failUrl = $baseUrl . '/aamarpay/fail';
        $cancelUrl = $baseUrl . '/aamarpay/cancel';
        Log::info('aamarPay callback URLs', ['success' => $successUrl, 'fail' => $failUrl]);

        // Prepare payment data
        $paymentData = [
            'store_id' => $this->store_id,
            'signature_key' => $this->signature_key,
            'tran_id' => $tran_id,
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => 'BDT',
            'desc' => 'Order Payment - Order #' . $order->id,
            'cus_name' => $fullName,
            'cus_email' => $email,
            'cus_phone' => $phone,
            'success_url' => $successUrl,
            'fail_url' => $failUrl,
            'cancel_url' => $cancelUrl,
            'type' => 'json',
            'opt_a' => $order->id, // Store order ID in optional parameter
            'opt_b' => OrderLink::key($order->id), // proves the return is for this order
        ];

        // Add optional address fields if available
        if ($shipping) {
            $paymentData['cus_add1'] = $shipping->address ?? '';
            $paymentData['cus_city'] = $shipping->area ?? '';
            $paymentData['cus_country'] = 'Bangladesh';
        }

        // Update order with payment gateway info
        GatewayPayment::started($order, 'aamarpay');

        // Store transaction ID in session for verification
        Session::put('aamarpay_tran_id', $tran_id);
        Session::put('aamarpay_order_id', $order->id);

        // Make API call to aamarPay
        try {
            $responseData = \Illuminate\Support\Facades\Http::timeout(30)->post($this->base_url, $paymentData)->json();

            if (isset($responseData['result']) && $responseData['result'] === 'true' && isset($responseData['payment_url'])) {
                Log::info('aamarPay payment URL generated: ' . $responseData['payment_url']);
                return redirect($responseData['payment_url']);
            } else {
                Log::error('aamarPay API Error: ' . json_encode($responseData));
                Toastr::error('Payment initiation failed. Please try again.', 'Error!');
                return redirect()->back();
            }

        } catch (\Exception $e) {
            Log::error('aamarPay Checkout Error: ' . $e->getMessage());
            Toastr::error('Payment Error: ' . $e->getMessage(), 'Error!');
            return redirect()->back();
        }
    }

    /**
     * Handle successful payment callback
     */
    public function success(Request $request)
    {
        Log::info('aamarPay Success Callback', $request->all());

        // সেশন হারালেও ক্যালব্যাকে opt_a দিয়ে অর্ডার মিলবে (পেমেন্ট গেটওয়ে রিডাইরেক্টে সেশন অনেক সময় থাকে না)
        $orderId = Session::get('aamarpay_order_id') ?? $request->opt_a ?? $request->value1 ?? null;
        $orderId = $orderId ? (int) $orderId : null;

        if (!$orderId) {
            Log::warning('aamarPay success: order ID not found in session or request', $request->all());
            Toastr::error('Order not found.', 'Error!');
            return redirect()->route('customer.account');
        }

        $order = Order::where('id', $orderId)->first();

        if (!$order) {
            Toastr::error('Order not found.', 'Error!');
            return redirect()->route('customer.account');
        }

        // The callback's own status_code/pay_status are only hints; aamarPay's server has the final word.
        $merTxnId = (string) ($request->mer_txnid ?? Session::get('aamarpay_tran_id') ?? '');
        $verified = $this->verifiedPayment($order, $merTxnId);

        if ($verified && GatewayPayment::received($order, 'aamarpay', $verified['amount'], $verified['trx_id'], $request->cus_phone)) {
            $payment = Payment::where('order_id', $order->id)->first();

            // Create digital downloads if applicable
            $this->createDigitalDownloads($order);

            // Send Facebook Purchase event
            try {
                $customer = Customer::find($order->customer_id);
                $userData = [];
                
                // Get customer email or phone
                if ($customer && $customer->email) {
                    $userData['email'] = $customer->email;
                } elseif ($customer && $customer->phone) {
                    $userData['phone'] = $customer->phone;
                }
                
                // Get shipping phone if available
                $shipping = Shipping::where('order_id', $order->id)->first();
                if (empty($userData['phone']) && $shipping && $shipping->phone) {
                    $userData['phone'] = $shipping->phone;
                }
                
                // Get Facebook Pixel cookies if available
                if (isset($_COOKIE['_fbp'])) {
                    $userData['fbp'] = $_COOKIE['_fbp'];
                }
                if (isset($_COOKIE['_fbc'])) {
                    $userData['fbc'] = $_COOKIE['_fbc'];
                }
                
                // Send Purchase event after response is sent (non-blocking)
                register_shutdown_function(function () use ($order, $payment, $userData) {
                    try {
                        $orderDetails = $order->orderdetails ?? \App\Models\Order::with('orderdetails')->find($order->id)?->orderdetails ?? collect();
                        $contentIds  = $orderDetails->pluck('product_id')->map(fn($id) => (string)$id)->values()->toArray();
                        $contents    = $orderDetails->map(fn($i) => ['id' => (string)$i->product_id, 'quantity' => (int)$i->qty, 'item_price' => (float)$i->sale_price])->values()->toArray();
                        app(\App\Services\FacebookCapiService::class)->sendEvent('Purchase', [
                            'currency'     => 'BDT',
                            'value'        => $payment->amount ?? $order->amount,
                            'order_id'     => $order->invoice_id ?? $order->id,
                            'content_ids'  => $contentIds,
                            'contents'     => $contents,
                            'num_items'    => count($contents),
                            'content_type' => 'product',
                        ], $userData, [
                            'event_id'         => 'purchase_' . ($order->invoice_id ?? $order->id),
                            'event_source_url' => request()->fullUrl(),
                        ]);
                    } catch (\Exception $e) {
                        Log::error('Facebook CAPI Purchase event failed for order ' . $order->id . ': ' . $e->getMessage());
                    }
                });
            } catch (\Exception $e) {
                Log::error('Facebook CAPI setup failed for order ' . $order->id . ': ' . $e->getMessage());
            }

            Toastr::success('Thanks, Your payment was successful!', 'Success!');

            return $this->backTo($order);
        }

        if ($verified) {
            // Counted before, or less than the order total
            GatewayPayment::isPaid($order)
                ? Toastr::success('Thanks, Your payment was successful!', 'Success!')
                : Toastr::error('Your payment is less than the order total. Please contact us.', 'Error!');

            return $this->backTo($order);
        }

        // Payment failed, pending, or not confirmed by aamarPay
        $returning = $this->returningOrder($request);
        if ($returning) {
            GatewayPayment::failed($returning, 'aamarpay');
        }
        Toastr::error('Payment failed or incomplete.', 'Failed!');

        return $this->backTo($returning);
    }

    /**
     * Handle failed payment callback
     */
    public function fail(Request $request)
    {
        Log::info('aamarPay Fail Callback', $request->all());

        $order = $this->returningOrder($request);
        if ($order) {
            GatewayPayment::failed($order, 'aamarpay');
        }
        Toastr::error('Payment failed. Please try again.', 'Failed!');

        return $this->backTo($order);
    }

    /**
     * Handle cancelled payment
     */
    public function cancel(Request $request)
    {
        Log::info('aamarPay Payment Cancelled');

        $order = $this->returningOrder($request);
        if ($order) {
            GatewayPayment::failed($order, 'aamarpay', 'cancelled');
        }
        Toastr::error('Payment cancelled by user.', 'Cancelled!');

        return $this->backTo($order);
    }

    /**
     * Create digital downloads for order
     */
    private function createDigitalDownloads(Order $order)
    {
        $order->loadMissing('orderdetails.product');

        foreach ($order->orderdetails as $item) {
            $product = $item->product;

            if ($product && $product->is_digital == 1 && $product->digital_file) {
                DigitalDownload::firstOrCreate(
                    [
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'customer_id' => $order->customer_id,
                    ],
                    [
                        'token' => Str::uuid(),
                        'file_path' => $product->digital_file,
                        'remaining_downloads' => $product->download_limit ?? 5,
                        'expires_at' => $product->download_expire_days
                            ? now()->addDays($product->download_expire_days)
                            : null,
                    ]
                );
            }
        }
    }
}
