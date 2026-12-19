<?php

namespace Tests\Feature;

use App\Models\DeliveryThana;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderDetails;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipping;
use App\Models\User;
use App\Support\OrderPurpose;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WebsiteOrderDeliveryEditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_custom_charge_reprices_the_order_without_rewriting_items_or_received_payment(): void
    {
        [$order, $line, $payment] = $this->websiteOrder();
        $originalLine = $line->fresh()->getAttributes();
        $movementCount = InventoryMovement::where('order_id', $order->id)->count();

        $this->get(route('admin.order.edit', $order->invoice_id))
            ->assertOk()->assertSee('value="70"', false)->assertSee('Use area rate');

        $result = $this->post(route('admin.order.update'), $this->editData($order, 100) + ['grand_total' => 1, 'due' => 1]);
        $result->assertSessionHasNoErrors()->assertRedirect(route('admin.order.process', $order->invoice_id));

        $order->refresh();
        $this->assertEquals(100, $order->shipping_charge);
        $this->assertEquals(330, $order->amount);
        $this->assertEquals(200, $order->paid_amount);
        $this->assertEquals(130, $order->due_amount);
        $this->assertSame('partial', $order->payment_status);
        $this->assertEquals(200, $payment->fresh()->amount);
        $this->assertSame($originalLine, $line->fresh()->getAttributes());
        $this->assertEquals($movementCount, InventoryMovement::where('order_id', $order->id)->count());

        $this->get(route('admin.orders.invoice', $order))->assertOk()
            ->assertSeeInOrder(['Delivery', '&#2547;100', 'TOTAL', '&#2547;330'], false);
    }

    public function test_free_custom_delivery_and_location_change_preserve_pending_cod_as_due(): void
    {
        [$order, , $payment] = $this->websiteOrder('cod', 'pending', 300);
        $thana = DeliveryThana::active()->where('district_id', '<>', $order->shipping->district_id)->firstOrFail();

        $this->get(route('admin.order.edit', $order->invoice_id))->assertOk();
        $data = ['district_id' => $thana->district_id, 'thana_id' => $thana->id] + $this->editData($order, 0);
        $this->post(route('admin.order.update'), $data)->assertSessionHasNoErrors()->assertRedirect();

        $order->refresh();
        $this->assertEquals(0, $order->shipping_charge);
        $this->assertEquals(230, $order->amount);
        $this->assertEquals(0, $order->paid_amount);
        $this->assertEquals(230, $order->due_amount);
        $this->assertSame('pending', $payment->fresh()->payment_status);
        $this->assertEquals(0, $payment->fresh()->amount);
        $this->assertEquals($thana->id, $order->shipping->thana_id);
    }

    public function test_invalid_charge_or_location_leaves_the_order_and_shipping_untouched(): void
    {
        [$order] = $this->websiteOrder();
        $ship = $order->shipping->getAttributes();
        $url = route('admin.order.edit', $order->invoice_id);
        $this->get($url)->assertOk();

        foreach ([-1, 'NaN', '70.50'] as $invalid) {
            $this->from($url)->post(route('admin.order.update'), $this->editData($order, $invalid))
                ->assertSessionHasErrors('delivery_charge');
        }
        $this->from($url)->post(route('admin.order.update'), ['district_id' => 999999999] + $this->editData($order, 100))
            ->assertSessionHasErrors('thana_id');

        $this->assertEquals(70, $order->fresh()->shipping_charge);
        $this->assertSame($ship, $order->fresh()->shipping->getAttributes());
    }

    public function test_editing_an_item_discount_alongside_delivery_keeps_the_saved_price(): void
    {
        [$order, $line] = $this->websiteOrder();
        $this->get(route('admin.order.edit', $order->invoice_id))->assertOk();
        $this->post(route('admin.order.update'), $this->editData($order, 100) + ['line_discount' => [$line->id => 20]])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertEquals(310, $order->fresh()->amount);
        $this->assertEquals(110, $order->fresh()->due_amount);
        $this->assertEquals(50, $order->fresh()->discount);
        $this->assertEquals(260, $line->fresh()->sale_price);
        $this->assertEquals(100, $line->fresh()->purchase_price);
        $this->assertEquals(240, $line->fresh()->line_total);
    }

    public function test_a_giveaway_can_keep_zero_delivery_in_a_paid_delivery_area(): void
    {
        [$order, $line] = $this->websiteOrder('cod', 'pending', 0);
        $line->update(['sale_price' => 0]);
        $order->forceFill([
            'order_purpose' => OrderPurpose::PROMOTIONAL_GIVEAWAY,
            'amount' => 0,
            'shipping_charge' => 0,
            'discount' => 0,
        ])->saveQuietly();

        $this->get(route('admin.order.edit', $order->invoice_id))->assertOk();
        $this->post(route('admin.order.update'), $this->editData($order, 0))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(0, $order->fresh()->amount);
        $this->assertEquals(0, $order->fresh()->due_amount);
        $this->assertEquals(0, $order->fresh()->shipping_charge);
    }

    private function websiteOrder(string $method = 'bkash', string $status = 'partial', int $paymentAmount = 200): array
    {
        $admin = User::create([
            'name' => 'Delivery Edit Test Admin',
            'email' => 'delivery-edit-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));
        $this->actingAs($admin, 'admin');

        $thana = DeliveryThana::active()->where('delivery_charge', '>', 0)->where('delivery_charge', '<>', 70)->firstOrFail();
        $product = Product::withoutEvents(fn () => Product::create([
            'product_type' => 'physical',
            'name' => 'Current Product Name',
            'slug' => 'delivery-edit-' . Str::uuid(),
            'category_id' => 1,
            'new_price' => 400,
            'stock' => 10,
            'status' => 1,
        ]));
        $order = Order::create([
            'invoice_id' => 'EDIT-' . Str::upper(Str::random(12)),
            'amount' => 300,
            'shipping_charge' => 70,
            'discount' => 30,
            'paid_amount' => $status === 'partial' ? $paymentAmount : 0,
            'customer_id' => null,
            'order_status' => 1,
            'payment_status' => $status,
        ]);
        Shipping::create([
            'order_id' => $order->id,
            'customer_id' => null,
            'name' => 'Website Customer',
            'phone' => '01700000000',
            'address' => 'Saved address',
            'district_id' => $thana->district_id,
            'thana_id' => $thana->id,
        ]);
        $line = OrderDetails::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => 'Historical Product Name',
            'invoice_name' => 'Historical Invoice Name',
            'sale_price' => 260,
            'purchase_price' => 100,
            'qty' => 1,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'customer_id' => null,
            'amount' => $paymentAmount,
            'payment_method' => $method,
            'payment_status' => $status,
        ]);

        return [$order, $line, $payment];
    }

    private function editData(Order $order, int|string $charge): array
    {
        return [
            'order_id' => $order->id,
            'name' => $order->shipping->name,
            'phone' => $order->shipping->phone,
            'address' => $order->shipping->address,
            'district_id' => $order->shipping->district_id,
            'thana_id' => $order->shipping->thana_id,
            'delivery_charge' => $charge,
        ];
    }
}
