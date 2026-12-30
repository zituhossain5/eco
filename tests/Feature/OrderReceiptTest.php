<?php

namespace Tests\Feature;

use App\Models\Color;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipping;
use App\Models\Size;
use App\Models\User;
use App\Support\OrderPurpose;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OrderReceiptTest extends TestCase
{
    use DatabaseTransactions;

    public function test_website_documents_require_the_order_permissions(): void
    {
        $order = $this->order();
        $allowed = $this->userWithOrderAccess();
        $denied = $this->user();

        foreach (['invoice', 'print', 'download'] as $action) {
            $url = route('admin.orders.' . $action, $order);
            $this->get($url)->assertRedirect();
        }

        $this->actingAs($denied, 'admin');
        foreach (['invoice', 'print', 'download'] as $action) {
            $this->get(route('admin.orders.' . $action, $order))->assertForbidden();
        }

        $this->actingAs($allowed, 'admin')
            ->get(route('admin.orders.print', $order))
            ->assertOk();
    }

    public function test_website_receipt_uses_saved_lines_and_pending_cod_without_mutating_the_order(): void
    {
        $order = $this->order(['amount' => 1470, 'shipping_charge' => 150, 'discount' => 30, 'paid_amount' => 0]);
        $orderBefore = $order->fresh()->getAttributes();
        $payment = Payment::create([
            'order_id' => $order->id,
            'customer_id' => null,
            'amount' => 1470,
            'payment_status' => 'pending',
            'payment_method' => 'cod',
        ]);
        $paymentBefore = $payment->fresh()->getAttributes();
        Shipping::create([
            'order_id' => $order->id,
            'customer_id' => null,
            'name' => 'Receipt Buyer',
            'phone' => '01700000000',
            'address' => 'House 1, Mirpur',
            'area' => 'Mirpur, Dhaka',
        ]);
        $color = Color::create(['colorName' => 'Ocean Blue']);
        $size = Size::create(['sizeName' => '80 g']);
        $this->line($order, [
            'product_name' => 'Original Website Item',
            'product_color' => $color->id,
            'product_size' => $size->id,
            'qty' => 3,
            'sale_price' => 450,
        ]);
        Http::fake(['api.qrserver.com/*' => Http::response('', 503)]);

        $this->actingAs($this->userWithOrderAccess(), 'admin');

        $this->get(route('admin.orders.index', ['keyword' => $order->invoice_id]))
            ->assertOk()
            ->assertSee(route('admin.orders.invoice', $order))
            ->assertSee(route('admin.orders.print', $order));

        $this->get(route('admin.orders.invoice', $order))
            ->assertOk()
            ->assertSee(route('admin.orders.download', $order))
            ->assertSee(route('admin.orders.print', $order))
            ->assertSee('Original Website Item')
            ->assertSee('Ocean Blue · 80 g')
            ->assertSee('House 1, Mirpur, Dhaka')
            ->assertSeeInOrder(['Subtotal', '&#2547;1,350', 'Delivery', '&#2547;150', 'Order Discount', '&#2547;30', 'TOTAL', '&#2547;1,470'], false)
            ->assertSeeInOrder(['Amount Paid', '&#2547;0', 'Due', '&#2547;1,470', 'Cash on Delivery'], false)
            ->assertSee(urlencode(route('customer.order_track')), false);

        $this->get(route('admin.orders.print', $order))
            ->assertOk()
            ->assertSee('Original Website Item')
            ->assertSee('window.print()', false)
            ->assertDontSee('class="left-side-menu"', false);

        $pdf = $this->get(route('admin.orders.download', $order))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('Receipt-' . $order->invoice_id . '.pdf');

        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame(1, preg_match_all('~/Type\s*/Page\b~', $pdf->getContent()));
        $this->assertSame($orderBefore, $order->fresh()->getAttributes());
        $this->assertSame($paymentBefore, $payment->fresh()->getAttributes());
    }

    public function test_cancelled_zero_total_pack_receipt_keeps_the_bundle_name_and_saved_discount(): void
    {
        $order = $this->order([
            'order_status' => 11,
            'order_purpose' => OrderPurpose::PROMOTIONAL_GIVEAWAY,
        ]);
        $this->line($order, [
            'kitten_pack_id' => 1,
            'product_name' => 'Kitten Welcome Box',
            'invoice_name' => 'Kitten Box',
            'qty' => 1,
            'sale_price' => 569,
            'line_discount' => 569,
            'line_total' => 0,
        ]);

        $this->actingAs($this->userWithOrderAccess(), 'admin')
            ->get(route('admin.orders.print', $order))
            ->assertOk()
            ->assertSee('Kitten Welcome Box')
            ->assertSee('Cancelled')
            ->assertSeeInOrder(['Item Discount', '&#2547;569', 'TOTAL', '&#2547;0', 'Amount Paid', '&#2547;0', 'Due', '&#2547;0'], false)
            ->assertDontSee('Promotional Giveaway')
            ->assertDontSee('Paid via');
    }

    private function order(array $attributes = []): Order
    {
        return Order::create($attributes + [
            'invoice_id' => 'WEB-' . Str::upper(Str::random(12)),
            'is_manual_order' => false,
            'amount' => 0,
            'discount' => 0,
            'shipping_charge' => 0,
            'customer_id' => null,
            'order_status' => 1,
            'payment_status' => 'pending',
        ]);
    }

    private function line(Order $order, array $attributes): void
    {
        DB::table('order_details')->insert($attributes + ['order_id' => $order->id, 'purchase_price' => 300]);
    }

    private function userWithOrderAccess(): User
    {
        $user = $this->user();
        $user->givePermissionTo(array_map(fn ($name) => Permission::findOrCreate($name, 'admin'),
            ['orders.view', 'orders.print_invoice', 'customers.view_phone']));

        return $user;
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Order Receipt Staff',
            'email' => 'receipt-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
    }
}
