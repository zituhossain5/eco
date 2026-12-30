<?php

namespace Tests\Feature\Subscriptions;

use App\Access\AccessControl;
use App\Access\PermissionCatalog;
use App\Http\Middleware\AdminMiddleware;
use App\Models\Coupon;
use App\Models\User;
use App\Subscriptions\CurrentStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The dashboard of a locked store (prompt §4, §8 test 8; docs/saas-plan.md §10 decision 4). */
class DashboardLockTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesTwoStores;

    private const HOST = 'http://a.saas.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->period($this->storeA, '2026-01-01', '2026-06-30');
        $this->dhaka('2026-06-30 23:59:59');
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_people_already_logged_in_are_blocked_at_midnight(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());
        $staff = $this->onStore('a', fn () => $this->staffWith('coupons.view'));
        $this->actingAsAt('a', $staff)->get(self::HOST.'/admin/coupon/manage')->assertOk();
        $this->actingAsAt('a', $owner)->get(self::HOST.'/admin/coupon/manage')->assertOk();

        $this->dhaka('2026-07-01 00:00:00');
        $this->actingAsAt('a', $owner)->get(self::HOST.'/admin/coupon/manage')->assertRedirect(self::HOST.'/admin/subscription');
        $this->actingAsAt('a', $staff)->get(self::HOST.'/admin/coupon/manage')->assertStatus(403)
            ->assertSee('contact your store admin')->assertDontSee('payment', false);
    }

    public function test_every_dashboard_address_is_closed_for_owner_and_staff(): void
    {
        $this->dhaka('2026-07-01 00:00:00');
        $owner = $this->onStore('a', fn () => $this->owner());
        $staff = $this->onStore('a', fn () => $this->staffWith(...array_filter(PermissionCatalog::storeNames(), [PermissionCatalog::class, 'isGrantable'])));

        $this->actingAsAt('a', $owner);
        $access = app(AccessControl::class);
        $open = $answered = [];
        foreach ($this->dashboardRoutes() as $route) {
            $name = $route->getName();
            $this->assertFalse($access->allowsRoute($staff, $name), "staff: {$name}");
            if ($access->allowsRoute($owner, $name)) {
                $open[] = $name;
            }
            // 404 (no such record) and 429 (too many clicks) are answered before the lock is reached.
            $method = $route->methods()[0];
            $status = $this->json($method, self::HOST.'/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()))->getStatusCode();
            if (! in_array($status, [403, 404, 429], true)) {
                $answered["{$method} {$name}"] = $status;
            }
        }

        $this->assertSame(['admin.subscription.show', 'admin.subscription.pay'], $open);
        $this->assertSame(['GET admin.subscription.show' => 200, 'POST admin.subscription.pay' => 422], $answered);
    }

    public function test_logging_in_to_a_locked_store_leads_to_the_right_page(): void
    {
        $this->dhaka('2026-07-01 08:00');
        $owner = $this->onStore('a', fn () => $this->owner());

        $this->post(self::HOST.'/login', ['email' => $owner->email, 'password' => 'secret-pass'])->assertRedirect(self::HOST.'/admin/dashboard');
        $this->get(self::HOST.'/admin/dashboard')->assertRedirect(self::HOST.'/admin/subscription');
        $this->get(self::HOST.'/admin/subscription')->assertOk();
        // The shop's home page is closed, so logging out goes to the login page.
        $this->post(self::HOST.'/logout')->assertRedirect(self::HOST.'/login');
    }

    public function test_scheduled_and_suspended_stores_are_closed_even_with_view_only(): void
    {
        $this->storeA->update(['expired_access' => 'view_only']);
        $owner = $this->onStore('a', fn () => $this->owner());

        $this->period($this->storeA, '2026-08-01', null);
        $this->actingAsAt('a', $owner)->get(self::HOST.'/admin/coupon/manage')->assertRedirect(self::HOST.'/admin/subscription');

        $this->period($this->storeA, '2026-01-01', null);
        $this->storeA->update(['status' => 'suspended', 'suspend_reason' => 'internal note']);
        $this->actingAsAt('a', $owner)->get(self::HOST.'/admin/coupon/manage')->assertRedirect(self::HOST.'/admin/subscription');
        $this->get(self::HOST.'/admin/subscription')->assertOk()->assertSee('Suspended')->assertDontSee('internal note');
    }

    public function test_a_view_only_owner_can_look_but_not_save(): void
    {
        $this->storeA->update(['expired_access' => 'view_only']);
        $this->dhaka('2026-07-01 08:00');
        [$owner, $staff, $coupon] = $this->onStore('a', fn () => [$this->owner(), $this->staffWith('coupons.view'), Coupon::create(['code' => 'OLD', 'value' => 5])]);

        $this->actingAsAt('a', $owner)->get(self::HOST.'/admin/coupon/manage')->assertOk()
            ->assertSee('view only')->assertSee('id="admin-access"', false);
        foreach (['/admin/coupon/create', "/admin/coupon/{$coupon->id}/edit", '/admin/clear-cache', '/admin/change-password'] as $page) {
            $this->get(self::HOST.$page)->assertStatus(403)->assertSee('view only');
        }
        foreach (['orders', 'purchases', 'expenses', 'stock', 'profit-loss'] as $report) {
            $this->get(self::HOST."/admin/reports/{$report}")->assertOk();
            $this->get(self::HOST."/admin/reports/{$report}?export=csv")->assertStatus(403);
        }
        // Its "seen" button saves something, so the new-order popup would come back on every page.
        $this->get(self::HOST.'/admin/dashboard')->assertOk()->assertDontSee('dismissUrl');
        $this->post(self::HOST.'/admin/coupon/save', ['code' => 'NEW', 'value' => 5])->assertStatus(403);
        $this->delete(self::HOST."/admin/coupon/destroy/{$coupon->id}")->assertStatus(403);
        $this->assertSame(['OLD'], $this->onStore('a', fn () => Coupon::pluck('code')->all()));

        $this->actingAsAt('a', $staff)->get(self::HOST.'/admin/coupon/manage')->assertStatus(403)->assertSee('contact your store admin');
    }

    /** Some old pages change data when opened by link; none of those may be reachable in view-only mode. */
    public function test_view_only_pages_open_and_write_nothing(): void
    {
        $this->storeA->update(['expired_access' => 'view_only']);
        $this->dhaka('2026-07-01 08:00');
        Http::fake();
        $owner = $this->onStore('a', fn () => $this->owner());
        $product = $this->onStore('a', fn () => $this->makeProduct('Tea'));
        $customer = $this->onStore('a', fn () => \App\Models\Customer::create(['name' => 'Rahim', 'phone' => '01711000000', 'status' => 1]));
        $order = $this->onStore('a', function () use ($product, $customer) {
            $order = \App\Models\Order::create([
                'invoice_id' => 'VIEW-1', 'amount' => 20, 'paid_amount' => 0, 'due_amount' => 20, 'discount' => 0, 'shipping_charge' => 0,
                'customer_id' => $customer->id, 'order_status' => 1, 'payment_status' => 'unpaid',
            ]);
            (new \App\Models\Shipping)->forceFill(['order_id' => $order->id, 'customer_id' => $customer->id, 'name' => 'Rahim', 'phone' => '01711000000', 'address' => 'Dhaka'])->save();
            (new \App\Models\OrderDetails)->forceFill(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => 'Tea', 'purchase_price' => 10, 'sale_price' => 20, 'qty' => 1])->save();

            return $order;
        });
        $ids = ['admin.order.quick_view' => $order->id];
        // Detail pages without a record in this test; their controllers only read (checked by hand, December 2026).
        $noRecord = [
            'backEnd.complaints.attachment', 'purchases.invoice', 'admin.employees.show', 'admin.salaries.show', 'admin.salary_payments.show',
            'roles.show', 'admin.manual_orders.show', 'admin.refunds.show', 'admin.delivery-boys.wallet',
        ];
        $this->actingAsAt('a', $owner);

        $writes = $failed = [];
        DB::listen(function ($query) use (&$writes, &$page) {
            if ($page && preg_match('/^\s*(insert|update|delete|replace|truncate|alter|drop|create)\b/i', $query->sql)) {
                $writes[] = "{$page}: {$query->sql}";
            }
        });
        $visited = 0;
        $missing = [];
        foreach ($this->dashboardRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $page = '/'.str_replace(['{slug}', '{id}', '{order}', '{invoice_id}'], ['all', $ids[$route->getName()] ?? $product->id, $order->id, $order->invoice_id], $route->uri()).($route->getName() === 'customers.profile' ? "?id={$customer->id}" : '');
            $status = $this->get(self::HOST.$page)->getStatusCode();
            $allowed = app(AccessControl::class)->allowsRoute($owner, $route->getName());
            $visited += $allowed ? 1 : 0;
            if ($allowed && $status === 404) {
                $missing[] = $route->getName();
            }
            if ($allowed ? $status >= 500 : ! in_array($status, [403, 404], true)) {
                $failed[] = "{$page}: {$status}";
            }
        }
        $page = null;

        $this->assertSame([], $writes);
        $this->assertSame([], $failed);
        $this->assertEqualsCanonicalizing($noRecord, $missing);
        $this->assertGreaterThan(60, $visited);
    }

    public function test_the_other_store_is_not_affected(): void
    {
        $this->dhaka('2026-07-01 08:00');
        $owner = $this->onStore('b', fn () => $this->owner());

        $this->actingAsAt('b', $owner)->get('http://b.saas.test/admin/coupon/manage')->assertOk();
    }

    public function test_without_the_platform_there_is_no_lock_and_no_subscription_page(): void
    {
        $this->storeA->update(['status' => 'suspended']);
        config(['platform.enabled' => false]);
        $owner = $this->owner();

        $this->assertNull(app(CurrentStore::class)->status());
        $this->actingAs($owner, 'admin')->get(self::HOST.'/admin/coupon/manage')->assertOk()->assertDontSee('My Subscription');
        $this->get(self::HOST.'/admin/subscription')->assertStatus(403);
    }

    private function dashboardRoutes(): array
    {
        return array_filter(Route::getRoutes()->getRoutes(), fn ($route) => in_array(AdminMiddleware::class, Route::gatherRouteMiddleware($route), true));
    }
}
