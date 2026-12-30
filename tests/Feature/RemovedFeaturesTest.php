<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Services\CourierWebhookOrderService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 1b: the vendor marketplace, the reseller programme, the mobile app API
 * and the hidden super login are removed; the shop around them keeps working.
 */
class RemovedFeaturesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mobile_app_api_is_gone(): void
    {
        $this->get('/api/v1/app-config')->assertNotFound();
        $this->get('/api/v1/mobile/products')->assertNotFound();
        $this->postJson('/api/v1/mobile/auth/login', ['phone' => '01700000000', 'password' => 'x'])->assertNotFound();
    }

    public function test_hidden_super_login_is_gone(): void
    {
        $this->get('/super/7575')->assertNotFound();
        $this->assertFalse(Route::has('super.login'));
        $this->assertFalse(Route::has('super.login.submit'));
        $this->assertFalse(Route::has('super.clear'));
    }

    public function test_vendor_and_reseller_pages_are_gone_even_when_switched_on(): void
    {
        config(['business.vendor_enabled' => true, 'business.reseller_enabled' => true]);

        foreach (['/vendor/dashboard', '/vendor/products', '/reseller/dashboard', '/reseller/products', '/r/any-shop', '/r/any-shop/order', '/shop/any-shop', '/sellers'] as $url) {
            $this->get($url)->assertNotFound();
        }

        $admin = $this->admin();
        foreach (['/admin/vendors', '/admin/vendor-verifications', '/admin/vendor-withdrawals', '/admin/resellers', '/admin/reseller-verifications', '/admin/reseller-withdrawals', '/admin/reseller-deposits', '/admin/reseller-orders'] as $url) {
            $this->actingAs($admin, 'admin')->get($url)->assertNotFound();
        }

        $left = collect(Route::getRoutes()->getRoutesByName())->keys()
            ->filter(fn (string $name) => preg_match('/^(vendor\.|reseller\.|admin\.vendor|admin\.reseller)/', $name))
            ->values()->all();
        $this->assertSame([], $left, 'Vendor/reseller routes still registered');
    }

    public function test_no_code_points_at_removed_features(): void
    {
        $patterns = [
            "route('vendor.", 'route("vendor.', "route('reseller.", 'route("reseller.',
            "route('admin.vendor", "route('admin.reseller", "'reseller.order.success'", "'reseller.dashboard'", "'vendor.dashboard'",
            'Models\\Vendor', 'Models\\Reseller', 'ResellerOrderHelper', 'landing_url(',
            'business.vendor_enabled', 'business.reseller_enabled',
        ];
        $roots = ['app', 'routes', 'bootstrap/app.php', 'config', 'database/seeders', 'resources/views'];
        $skip = ['resources/views/vendor/mail', 'resources/views/vendor/notifications', 'resources/views/vendor/pagination'];

        $hits = [];
        foreach ($roots as $root) {
            $path = base_path($root);
            $files = is_file($path) ? [$path] : iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)));
            foreach ($files as $file) {
                $file = (string) $file;
                $relative = str_replace('\\', '/', substr($file, strlen(base_path()) + 1));
                if (! str_ends_with($file, '.php') || collect($skip)->contains(fn ($s) => str_starts_with($relative, $s))) {
                    continue;
                }
                $text = file_get_contents($file);
                foreach ($patterns as $pattern) {
                    if (str_contains($text, $pattern)) {
                        $hits[] = "{$relative}: {$pattern}";
                    }
                }
                // Same-namespace uses need no import: Vendor::class, ResellerDeposit::where(...).
                if (preg_match('/(?<![\\\\\w])(Vendor(Wallet|WalletTransaction|Withdrawal)?|Reseller\w*)::/', $text, $m)) {
                    $hits[] = "{$relative}: {$m[0]}";
                }
            }
        }

        $this->assertSame([], $hits, "Code still points at removed features:\n" . implode("\n", $hits));
    }

    public function test_vendor_or_reseller_account_cannot_open_admin(): void
    {
        foreach (['vendor', 'reseller'] as $roleName) {
            $user = User::create([
                'name' => "Old {$roleName}",
                'email' => "old-{$roleName}-" . Str::uuid() . '@example.test',
                'password' => bcrypt('secret'),
                'status' => 1,
            ]);
            $user->assignRole(Role::findOrCreate($roleName, 'admin'));

            $this->actingAs($user, 'admin')->get('/admin/dashboard')->assertRedirect(route('login'));
            $this->assertGuest('admin');

            // Admin screens in the blog/testimonial group must use the same gate.
            foreach (['/admin/testimonials', '/admin/kitten-packs'] as $path) {
                $this->actingAs($user, 'admin')->get($path)->assertRedirect(route('login'));
                $this->assertGuest('admin');
            }
        }

        $this->actingAs($this->admin(), 'admin')->get('/admin/testimonials')->assertOk();
    }

    public function test_courier_status_change_on_an_old_reseller_order_still_works(): void
    {
        foreach ([1 => 'Pending', 6 => 'Completed', 11 => 'Cancelled'] as $id => $name) {
            OrderStatus::query()->firstOrCreate(['id' => $id], ['name' => $name, 'slug' => Str::slug($name), 'status' => 1]);
        }

        foreach ([6, 11] as $newStatus) {
            $order = Order::create([
                'invoice_id' => 'OLDRES-' . Str::upper(Str::random(10)),
                'amount' => 400, 'paid_amount' => 0, 'due_amount' => 400, 'discount' => 0, 'shipping_charge' => 60,
                'customer_id' => null, 'order_status' => 1, 'payment_status' => 'unpaid',
            ]);
            $order->forceFill(['reseller_profit' => 50, 'customer_payable_amount' => 460])->save();

            $this->assertTrue(app(CourierWebhookOrderService::class)->applyStatusChange($order, $newStatus, 'Test'));
            $this->assertSame($newStatus, (int) $order->refresh()->order_status);
        }
    }

    public function test_admin_product_pages_work_without_vendors(): void
    {
        $product = \App\Models\Product::create([
            'product_type' => 'physical', 'name' => 'No Vendor ' . Str::uuid(), 'slug' => 'no-vendor-' . Str::uuid(),
            'category_id' => 1, 'new_price' => 100, 'stock' => 5, 'status' => 1,
            'approval_status' => 'pending', 'is_wholesale' => 1,
        ]);
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->get(route('products.index'))->assertRedirect(route('inhouse.products.index'));
        foreach ([route('products.show', $product->id), route('products.pending'), route('admin.products.wholesale'), route('inhouse.products.index'), route('inhouse.products.show', $product->id)] as $url) {
            $this->actingAs($admin, 'admin')->get($url)->assertOk();
        }
        // Vendor-submitted wholesale products (never had admin screens) are gone.
        $this->assertFalse(Route::has('admin.wholesale_products.index'));
    }

    public function test_store_pages_have_no_cat_shop_default_text(): void
    {
        DB::table('seo_settings')->update(['meta_title' => null, 'meta_description' => null]);
        \App\Models\GeneralSetting::create(['name' => 'Neutral Shop', 'white_logo' => 'logo.png', 'dark_logo' => 'logo.png', 'favicon' => 'favicon.ico', 'status' => 1]);
        \App\Models\Contact::firstOrCreate(['status' => 1], ['id' => (\App\Models\Contact::max('id') ?? 0) + 1, 'phone' => '01900000000', 'email' => 'info@example.test', 'address' => 'Dhaka']);

        foreach (['/', '/brands', '/blogs'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            foreach (['Cat Food', 'cat food', 'Cat Parent', 'cat parent', 'How is Your Cat'] as $text) {
                $this->assertStringNotContainsString($text, $html, "{$url} still says '{$text}'");
            }
        }
    }

    public function test_admin_can_still_delete_a_customer_and_old_app_tokens_go_with_it(): void
    {
        $customer = Customer::create(['name' => 'App User', 'phone' => '0171' . random_int(1000000, 9999999), 'password' => bcrypt('x'), 'status' => 'active']);
        DB::table('personal_access_tokens')->insert([
            'id' => (int) DB::table('personal_access_tokens')->max('id') + 1,
            'tokenable_type' => Customer::class, 'tokenable_id' => $customer->id,
            'name' => 'mobile', 'token' => hash('sha256', Str::random(40)), 'abilities' => '["*"]',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin(), 'admin')
            ->delete(route('customers.destroy', $customer->id))
            ->assertRedirect();

        $this->assertNull(Customer::find($customer->id));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_type', Customer::class)->where('tokenable_id', $customer->id)->count());
    }

    public function test_courier_webhooks_and_admin_cache_clear_stay(): void
    {
        foreach (['redx.webhook', 'steadfast.webhook', 'pathao.webhook', 'admin.clear.cache', 'uddoktapay.ipn', 'url-callback'] as $name) {
            $this->assertTrue(Route::has($name), "Route {$name} must stay");
        }
    }

    private function admin(): User
    {
        $admin = User::create([
            'name' => 'Removed Features Admin',
            'email' => 'removed-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));

        return $admin;
    }
}
