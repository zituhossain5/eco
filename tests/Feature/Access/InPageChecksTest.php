<?php

namespace Tests\Feature\Access;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipping;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\MakesStaff;
use Tests\TestCase;

/** Checks inside a page: price, revenue, customer phone and money edits (prompt §3.3). */
class InPageChecksTest extends TestCase
{
    use DatabaseTransactions, MakesStaff;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\OrderStatus::query()->firstOrCreate(['id' => 1], ['name' => 'Pending', 'slug' => 'pending', 'status' => 1]);
        \App\Models\GeneralSetting::create(['name' => 'Test Shop', 'white_logo' => 'logo.png', 'dark_logo' => 'logo.png', 'favicon' => 'favicon.ico', 'status' => 1]);
        (new \App\Models\Contact)->forceFill(['id' => (\App\Models\Contact::max('id') ?? 0) + 1, 'phone' => '09610000000', 'email' => 'shop@example.test', 'address' => 'Dhaka', 'status' => 1])->save();
        \Illuminate\Support\Facades\Cache::flush();
    }

    private const PHONE = '01712345678';

    private const MASKED = '017******78';

    public function test_prices_stay_as_saved_without_the_price_permission(): void
    {
        $product = $this->product();
        [$red, $blue] = array_map(fn ($name) => \App\Models\Color::create(['colorName' => $name, 'color' => '#000000', 'status' => 1])->id, ['Red', 'Blue']);
        $form = ['id' => $product->id, 'name' => 'Renamed', 'category_id' => 1, 'product_type' => 'physical',
            'description' => '<p>Text</p>', 'stock' => 7, 'status' => 1, 'new_price' => 1, 'old_price' => 2, 'purchase_price' => 3,
            'advance_amount' => 4, 'reseller_price' => 5, 'is_wholesale' => 1,
            'wholesale_price' => [['min_quantity' => 5, 'wholesale_price' => 1]],
            'variant_price' => [
                ['color_id' => $red, 'size_id' => null, 'price' => 1, 'stock' => 9],
                ['color_id' => $blue, 'size_id' => null, 'price' => 1, 'stock' => 9],
            ]];
        $product->variantPrices()->create(['color_id' => $red, 'price' => 640, 'stock' => 2]);

        $this->actingAs($this->staffWith('products.edit', 'products.view'), 'admin')
            ->post(route('products.update'), $form)->assertSessionHasNoErrors()->assertRedirect();

        $saved = $product->fresh();
        $this->assertSame('Renamed', $saved->name);
        $this->assertEquals([600, 700, 300, 50], [$saved->new_price, $saved->old_price, $saved->purchase_price, $saved->advance_amount]);
        $this->assertFalse((bool) $saved->is_wholesale);
        $this->assertSame(0, \App\Models\ProductWholesalePrice::where('product_id', $product->id)->count());
        $variants = $saved->variantPrices()->pluck('price', 'color_id');
        $this->assertEquals(640, $variants[$red]);
        $this->assertEquals(600, $variants[$blue], 'a new variant starts at the product price');
        $this->assertEquals(9, $saved->variantPrices()->where('color_id', $red)->value('stock'));

        $this->actingAs($this->staffWith('products.edit', 'products.view', 'products.edit_price'), 'admin')
            ->post(route('products.update'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals([1, 2, 3], [$product->fresh()->new_price, $product->fresh()->old_price, $product->fresh()->purchase_price]);
    }

    public function test_import_that_updates_products_needs_the_price_permission(): void
    {
        $file = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('products.xlsx', "PK\x03\x04");
        $this->actingAs($this->staffWith('products.import', 'products.edit'), 'admin')
            ->post(route('products.import.upload'), ['file' => $file(), 'mode' => 'update'])->assertForbidden();
    }

    public function test_dashboard_shows_only_the_allowed_numbers(): void
    {
        $this->actingAs($this->staffWith('dashboard.view', 'dashboard.card_orders'), 'admin')
            ->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Total Orders')->assertDontSee('Total Revenue')->assertDontSee('Fund Balance')
            ->assertDontSee('Recent Orders')->assertDontSee('Low Stock');

        $this->actingAs($this->staffWith('dashboard.view', 'reports.view_revenue'), 'admin')
            ->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Total Revenue')->assertSee('Fund Balance')->assertDontSee('Total Orders');
    }

    public function test_customer_phones_are_hidden_without_the_phone_permission(): void
    {
        [$order, $customer] = $this->orderWithCustomer();
        $manual = $this->manualOrder();
        $pages = [
            route('admin.orders', ['slug' => 'all', 'keyword' => $order->invoice_id]),
            route('admin.order.quick_view', $order->id),
            route('admin.order.invoice', $order->invoice_id),
            route('admin.order.process', $order->invoice_id),
            route('admin.order.edit', $order->invoice_id),
            route('admin.orders.poll_new', ['after_id' => $order->id - 1]),
            route('admin.courier_send.preview', ['order_ids' => [$order->id]]),
            route('admin.manual_orders.index', ['search' => $manual->invoice_id]),
            route('admin.manual_orders.show', $manual),
            route('admin.manual_orders.edit', $manual),
            route('customers.index', ['keyword' => $customer->name]),
            route('customers.profile', ['id' => $customer->id]),
            route('customers.edit', $customer->id),
            route('customers.search', ['q' => $customer->name]),
        ];
        $permissions = ['orders.view', 'orders.edit', 'orders.change_status', 'orders.send_courier', 'customers.view', 'customers.edit', 'fraud.check'];

        $this->actingAs($this->staffWith(...$permissions), 'admin');
        foreach ($pages as $page) {
            $response = $this->get($page);
            $this->assertSame(200, $response->status(), $page);
            $html = $response->getContent();
            $this->assertFalse(str_contains($html, self::PHONE), "$page shows the number");
            $this->assertTrue(str_contains($html, self::MASKED), "$page misses the hidden number");
        }

        $this->actingAs($this->staffWith(...[...$permissions, 'customers.view_phone']), 'admin');
        foreach ($pages as $page) {
            $this->assertTrue(str_contains($this->get($page)->assertOk()->getContent(), self::PHONE), "$page misses the number");
        }
    }

    public function test_saving_a_form_with_a_hidden_phone_keeps_the_real_number(): void
    {
        [$order, $customer] = $this->orderWithCustomer();
        $this->actingAs($this->staffWith('orders.change_status', 'customers.edit', 'customers.view'), 'admin');

        $this->post(route('admin.order_change'), ['id' => $order->id, 'name' => 'New Name', 'phone' => self::MASKED,
            'address' => 'Dhaka', 'status' => $order->order_status])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('customers.update'), ['hidden_id' => $customer->id, 'name' => 'New Name', 'phone' => '01999999999',
            'status' => 1])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([self::PHONE, 'New Name'], [$order->shipping()->first()->phone, $order->shipping()->first()->name]);
        $this->assertSame([self::PHONE, 'New Name'], [$customer->fresh()->phone, $customer->fresh()->name]);
    }

    public function test_money_edits_follow_their_own_permission(): void
    {
        $expense = Expense::query()->includedInAccounting()->first()
            ?? Expense::create(['title' => 'Rent', 'category' => 'Rent', 'amount' => 10, 'expense_date' => today(), 'note' => 'x', 'created_by' => 1]);

        $this->actingAs($this->staffWith('expenses.view'), 'admin');
        $this->get(route('admin.expenses.index'))->assertOk()->assertDontSee(route('admin.expenses.edit', $expense->id));
        $this->get(route('admin.expenses.edit', $expense->id))->assertForbidden();
        $this->delete(route('admin.expenses.destroy', $expense->id))->assertForbidden();

        $this->actingAs($this->staffWith('expenses.view', 'expenses.edit'), 'admin')
            ->get(route('admin.expenses.edit', $expense->id))->assertOk();
        $this->delete(route('admin.expenses.destroy', $expense->id))->assertForbidden();
        $this->post(route('purchases.store'), ['purchase_mode' => 'historical'])->assertForbidden();
    }

    public function test_historical_purchases_need_the_edit_permission(): void
    {
        $this->actingAs($this->staffWith('purchases.view', 'purchases.create'), 'admin')
            ->post(route('purchases.store'), ['purchase_mode' => 'historical'])->assertForbidden();
    }

    private function product(): Product
    {
        return Product::create(['product_type' => 'physical', 'name' => 'Price Test', 'slug' => 'price-'.Str::uuid(), 'category_id' => 1,
            'new_price' => 600, 'old_price' => 700, 'purchase_price' => 300, 'advance_amount' => 50, 'stock' => 5, 'status' => 1]);
    }

    /** @return array{0: Order, 1: Customer} */
    private function orderWithCustomer(): array
    {
        $tag = 'phone-'.Str::lower(Str::random(8));
        $customer = Customer::create(['name' => $tag, 'slug' => $tag, 'phone' => self::PHONE, 'password' => bcrypt('x'), 'status' => 'active']);
        $order = Order::create(['invoice_id' => $tag, 'amount' => 100, 'discount' => 0, 'shipping_charge' => 0, 'customer_id' => $customer->id,
            'order_status' => 1, 'traffic_source' => 'direct', 'payment_status' => 'pending']);
        Shipping::create(['order_id' => $order->id, 'customer_id' => $customer->id, 'name' => $tag, 'phone' => self::PHONE, 'address' => 'Dhaka', 'area' => 'Dhaka']);
        $order->orderdetails()->create(['order_id' => $order->id, 'product_id' => $this->product()->id, 'product_name' => 'Tea',
            'purchase_price' => 1, 'sale_price' => 100, 'qty' => 1]);

        return [$order, $customer];
    }

    private function manualOrder(): Order
    {
        $tag = 'manual-'.Str::lower(Str::random(8));
        $order = Order::create(['invoice_id' => $tag, 'invoice_number' => $tag, 'is_manual_order' => 1, 'amount' => 100, 'discount' => 0,
            'shipping_charge' => 0, 'order_status' => 1, 'order_source' => 'manual', 'payment_status' => 'pending', 'payment_method' => 'cash',
            'manual_customer_name' => $tag, 'manual_customer_phone' => self::PHONE, 'manual_customer_address' => 'Dhaka']);
        Shipping::create(['order_id' => $order->id, 'name' => $tag, 'phone' => self::PHONE, 'address' => 'Dhaka', 'area' => 'Dhaka']);

        return $order;
    }
}
