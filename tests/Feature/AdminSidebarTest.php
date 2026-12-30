<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The grouped admin sidebar: sections, permission-based visibility and the active section.
 */
class AdminSidebarTest extends TestCase
{
    use DatabaseTransactions;

    private const SECTIONS = ['Sales &amp; Operations', 'Products &amp; Stock', 'Customers', 'Fraud &amp; Risk',
        'Finance', 'Marketing &amp; Content', 'Team &amp; Access', 'Settings', 'Tools'];

    public function test_a_full_admin_sees_every_section_in_order(): void
    {
        $html = $this->actingAs($this->admin(), 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
        $menu = $this->sidebar($html);

        $positions = array_map(fn ($label) => strpos($menu, '<span class="bg-menu-group-label">' . $label . '</span>'), self::SECTIONS);
        $this->assertNotContains(false, $positions, 'every section label is shown');
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'sections appear in the agreed order');

        $this->assertStringContainsString('id="bg-menu-search"', $menu);
        $this->assertMatchesRegularExpression('/data-menu-group="settings" data-default-collapsed="1"/', $menu);
        $this->assertMatchesRegularExpression('/data-menu-group="sales" data-default-collapsed="0"/', $menu);
    }

    public function test_items_sit_in_their_sections_and_customers_left_the_users_submenu(): void
    {
        $menu = $this->sidebar($this->actingAs($this->admin(), 'admin')->get(route('admin.dashboard'))->getContent());

        $this->assertSectionHas($menu, 'Sales &amp; Operations', ['Orders', 'Refunds']);
        $this->assertSectionHas($menu, 'Products &amp; Stock', ['Products', 'Kitten Packs', 'Inventory', 'Purchases', 'Suppliers']);
        $this->assertSectionHas($menu, 'Customers', ['Customers', 'Reviews', 'Complaints', 'Contact Messages', 'Newsletter Subscribers']);
        $this->assertSectionHas($menu, 'Fraud &amp; Risk', ['Manual Fraud Check']);
        $this->assertSectionHas($menu, 'Finance', ['Fund / Account', 'Expenses', 'Reports']);
        $this->assertSectionHas($menu, 'Settings', ['Site Settings', 'SEO Settings', 'Email Settings', 'Tracking &amp; Pixels',
            'API Integration', 'Fraud API Settings', 'Order Restriction', 'Order Status', 'IP Block', 'Delivery Locations', 'Cron Job', 'Error Log']);
        $this->assertSectionHas($menu, 'Tools', ['POS System', 'Delivery']);
        $this->assertSame(1, substr_count($menu, 'href="#sidebar-delivery-module"'));

        foreach (['admin.manual_orders.create', 'admin.products.wholesale', 'colors.index', 'sizes.index'] as $route) {
            $this->assertStringNotContainsString('href="' . route($route) . '"', $menu);
        }

        // The permission list lives in code now: no Permissions page, and customers have their own item.
        preg_match('/id="sidebar-users">(.*?)<\/div>/s', $menu, $users);
        $this->assertStringContainsString(route('roles.index'), $users[1]);
        $this->assertStringNotContainsString('permissions/manage', $menu);
        $this->assertStringNotContainsString(route('customers.index'), $users[1]);
        $this->assertSame(1, substr_count($menu, 'href="' . route('customers.index') . '"'));
    }

    public function test_a_limited_admin_sees_only_their_sections_without_empty_labels(): void
    {
        $menu = $this->sidebar($this->actingAs($this->limitedAdmin(['fraud.check', 'orders.view']), 'admin')
            ->get(route('manualFraud.page'))->assertOk()->getContent());

        foreach (['Sales &amp; Operations', 'Fraud &amp; Risk'] as $label) {
            $this->assertStringContainsString('<span class="bg-menu-group-label">' . $label . '</span>', $menu);
        }
        foreach (['Finance', 'Marketing &amp; Content', 'Team &amp; Access', 'Settings', 'Customers', 'Tools'] as $label) {
            $this->assertStringNotContainsString('<span class="bg-menu-group-label">' . $label . '</span>', $menu);
        }
        $this->assertStringNotContainsString(route('admin.fraud.index'), $menu);        // needs settings.fraud_api
        $this->assertStringNotContainsString(route('admin.order.restriction.setting.index'), $menu); // needs settings.order_restriction
        $this->assertStringNotContainsString(route('admin.sms.custom.page'), $menu); // needs sms.send
    }

    public function test_a_deep_page_opens_its_section_and_submenu(): void
    {
        $product = Product::create([
            'product_type' => 'physical', 'name' => 'Sidebar Test Product', 'slug' => 'sidebar-test-' . Str::uuid(),
            'category_id' => 1, 'new_price' => 10, 'stock' => 0, 'status' => 1,
        ]);

        $menu = $this->sidebar($this->actingAs($this->admin(), 'admin')
            ->get(route('products.edit', $product->id))->assertOk()->getContent());

        $this->assertMatchesRegularExpression('/<li class="menuitem-active">\s*<a href="#siebar-product"/', $menu);
        $this->assertStringContainsString('<div class="collapse show" id="siebar-product">', $menu);
        $this->assertStringContainsString('<div class="collapse" id="sidebar-orders">', $menu);
    }

    public function test_order_status_shortcuts_filter_the_list_and_keep_search_filters(): void
    {
        $slug = 'sidebar-status-' . Str::lower(Str::random(8));
        $status = OrderStatus::create(['name' => 'Navigation Test', 'slug' => $slug, 'status' => 1]);
        $matching = Order::create([
            'invoice_id' => $slug . '-direct', 'amount' => 100, 'discount' => 0, 'shipping_charge' => 0,
            'customer_id' => null, 'order_status' => $status->id, 'traffic_source' => 'direct', 'payment_status' => 'pending',
        ]);
        $otherSource = Order::create([
            'invoice_id' => $slug . '-google', 'amount' => 100, 'discount' => 0, 'shipping_charge' => 0,
            'customer_id' => null, 'order_status' => $status->id, 'traffic_source' => 'google', 'payment_status' => 'pending',
        ]);

        $filters = ['keyword' => $slug, 'traffic_source' => 'direct'];
        $url = route('admin.orders', ['slug' => $slug] + $filters);
        $html = $this->actingAs($this->admin(), 'admin')->get($url)->assertOk()
            ->assertSee($matching->invoice_id)
            ->assertDontSee($otherSource->invoice_id)
            ->assertSee(route('admin.manual_orders.create'))
            ->assertDontSee('POS অর্ডার')
            ->getContent();

        $this->assertMatchesRegularExpression('/class="oi-status-link active"\s+aria-current="page"\s+href="' . preg_quote(e($url), '/') . '">\s*Navigation Test\s+<span class="oi-status-count">2<\/span>/', $html);
        $this->assertStringContainsString('href="' . e(route('admin.orders', ['slug' => 'all'] + $filters)) . '"', $html);
        $menu = $this->sidebar($html);
        $this->assertStringContainsString('<div class="collapse show" id="sidebar-orders">', $menu);
        $this->assertStringNotContainsString(route('admin.orders', ['slug' => $slug]), $menu);

        $this->get(route('admin.manual_orders.index'))->assertOk()
            ->assertSee('Add Manual Order')->assertSee(route('admin.manual_orders.create'));
    }

    public function test_fraud_api_settings_marks_the_settings_group_active(): void
    {
        $url = route('admin.fraud.index');
        $html = $this->actingAs($this->limitedAdmin(['settings.fraud_api']), 'admin')->get($url)->assertOk()->getContent();
        $menu = $this->sidebar($html);

        $this->assertSectionHas($menu, 'Settings', ['Fraud API Settings']);
        $this->assertMatchesRegularExpression('/<li class="menuitem-active">\s*<a href="' . preg_quote($url, '/') . '"/', $menu);
        $this->assertStringNotContainsString('data-menu-group="fraud"', $menu);
    }

    public function test_dashboard_quick_actions_follow_module_permissions(): void
    {
        $this->actingAs($this->limitedAdmin(['orders.view', 'orders.create', 'products.view', 'inventory.view']), 'admin');
        $html = view('backEnd.admin.partials.quick-actions')->render();

        foreach (['admin.manual_orders.create', 'inhouse.products.index', 'admin.inventory.dashboard'] as $route) {
            $this->assertStringContainsString(route($route), $html);
        }
        $this->assertStringNotContainsString(route('products.create'), $html);
        $this->assertStringNotContainsString(route('purchases.index') . '#purchase-entry', $html);

        $this->actingAs($this->admin(), 'admin');
        $html = view('backEnd.admin.partials.quick-actions')->render();
        $this->assertStringContainsString(route('products.create'), $html);
        $this->assertStringContainsString(route('purchases.index') . '#purchase-entry', $html);
    }

    // ---------------------------------------------------------------- helpers

    private function sidebar(string $html): string
    {
        $start = strpos($html, '<div id="sidebar-menu"');
        $end = strpos($html, 'class="bg-menu-empty"', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    /** Items of a section: the top-level names between its label and the next label. */
    private function assertSectionHas(string $menu, string $label, array $names): void
    {
        $parts = preg_split('/<li class="bg-menu-group"/', $menu);
        $section = collect($parts)->first(fn ($part) => str_contains($part, '<span class="bg-menu-group-label">' . $label . '</span>'));
        $this->assertNotNull($section, "section $label");

        preg_match_all('/<\/i>\s*<span>\s*([^<]+?)\s*<\/span>/', $section, $matches);
        $this->assertSame($names, array_values(array_filter($matches[1], fn ($n) => in_array($n, $names, true))), "items of $label");
    }

    private function admin(): User
    {
        $admin = User::create([
            'name' => 'Sidebar Admin', 'email' => 'sidebar-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'), 'status' => 1,
        ]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));

        return $admin;
    }

    private function limitedAdmin(array $permissions): User
    {
        $role = Role::create(['name' => 'sidebar-limited-' . Str::random(8), 'guard_name' => 'admin']);
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }
        $role->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::create([
            'name' => 'Limited Admin', 'email' => 'limited-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'), 'status' => 1,
        ]);
        $user->assignRole($role);

        return $user;
    }
}
