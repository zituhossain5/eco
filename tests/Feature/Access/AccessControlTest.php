<?php

namespace Tests\Feature\Access;

use App\Access\AccessControl;
use App\Models\Platform\MerchantPermissionOverride;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Who may open what: account, store and role, in that order (prompt §3; §8 tests 3, 5, 6, 14). */
class AccessControlTest extends TestCase
{
    use MakesStaff, UsesTwoStores;

    private const A = 'http://a.saas.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_staff_without_orders_view_cannot_open_orders_by_url_or_ajax(): void
    {
        $staff = $this->onStore('a', fn () => $this->staffWith('products.view'));

        $this->actingAsAt('a', $staff)->get(self::A.'/admin/orders')
            ->assertForbidden()->assertSee('You do not have access');
        $this->actingAsAt('a', $staff)->getJson(self::A.'/admin/order/all/ajax')
            ->assertForbidden()->assertJson(['success' => false]);
        $this->actingAsAt('a', $staff)->get(self::A.'/admin/inhouse-products/manage')->assertOk();
    }

    public function test_one_action_does_not_open_another(): void
    {
        $staff = $this->onStore('a', fn () => $this->staffWith('orders.view'));

        $this->actingAsAt('a', $staff)->get(self::A.'/admin/orders')->assertOk();
        $this->actingAsAt('a', $staff)->post(self::A.'/admin/order/destroy', ['id' => 1])->assertForbidden();
        $this->actingAsAt('a', $staff)->get(self::A.'/admin/order-bulk-destroy')->assertForbidden();
    }

    public function test_route_without_a_permission_is_refused_even_for_the_owner(): void
    {
        Route::middleware(['web', 'auth:admin', 'admin'])->get('/admin/not-in-the-list', fn () => 'open')->name('admin.not_in_the_list');
        Route::getRoutes()->refreshNameLookups();
        $owner = $this->onStore('a', fn () => $this->owner());

        $this->actingAsAt('a', $owner)->get(self::A.'/admin/not-in-the-list')->assertForbidden();
    }

    public function test_removing_a_module_from_a_store_stops_owner_and_staff_on_the_next_request_and_gives_it_back(): void
    {
        [$owner, $staff] = $this->onStore('a', fn () => [$this->owner(), $this->staffWith('orders.view')]);
        $ownerB = $this->onStore('b', fn () => $this->owner());
        $this->actingAsAt('a', $staff)->get(self::A.'/admin/orders')->assertOk();

        $this->assertSame(0, Artisan::call('merchant:access', ['slug' => 'store-a', '--remove' => ['orders.*']]));

        $this->actingAsAt('a', $staff)->get(self::A.'/admin/orders')->assertForbidden();
        $this->actingAsAt('a', $owner)->get(self::A.'/admin/orders')->assertForbidden();
        $this->actingAsAt('b', $ownerB)->get('http://b.saas.test/admin/orders')->assertOk();

        $this->assertSame(0, Artisan::call('merchant:access', ['slug' => 'store-a', '--allow' => ['orders.*']]));
        $this->actingAsAt('a', $staff)->get(self::A.'/admin/orders')->assertOk();
        $this->assertSame(0, MerchantPermissionOverride::count());
    }

    public function test_access_command_refuses_unknown_names_and_server_tools(): void
    {
        $this->assertSame(1, Artisan::call('merchant:access', ['slug' => 'store-a', '--remove' => ['orders.*', 'nope.*']]));
        $this->assertSame(1, Artisan::call('merchant:access', ['slug' => 'store-a', '--allow' => ['system.cron']]));
        $this->assertSame(0, MerchantPermissionOverride::count());
    }

    public function test_server_tools_are_closed_to_store_owners_on_the_platform_and_open_on_a_single_store(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());
        foreach (['error-log', 'cron-jobs', 'backups'] as $page) {
            $this->actingAsAt('a', $owner)->get(self::A."/admin/{$page}")->assertForbidden();
        }

        config(['platform.enabled' => false]);
        $this->assertTrue($this->app->make(AccessControl::class)->storeAllows('system.error_log'));
    }

    public function test_deactivated_user_loses_access_on_the_next_request(): void
    {
        $staff = $this->onStore('a', fn () => $this->staffWith('orders.view'));
        $this->actingAsAt('a', $staff)->get(self::A.'/admin/orders')->assertOk();

        $this->onStore('a', fn () => $staff->newQuery()->whereKey($staff->id)->update(['status' => 0]));

        $this->actingAsAt('a', $staff->fresh())->get(self::A.'/admin/orders')->assertRedirect(self::A.'/login');
        $this->assertGuest('admin');
    }

    public function test_account_without_a_role_can_open_nothing_but_its_password_page(): void
    {
        $user = $this->onStore('a', fn () => $this->account());

        $this->actingAsAt('a', $user)->get(self::A.'/admin/orders')->assertForbidden();
        $this->actingAsAt('a', $user)->get(self::A.'/admin/change-password')->assertOk();
    }

    public function test_staff_without_the_dashboard_land_on_a_page_they_can_open(): void
    {
        $staff = $this->onStore('a', fn () => $this->staffWith('orders.view'));

        $this->actingAsAt('a', $staff)->get(self::A.'/admin/dashboard')->assertRedirect(self::A.'/admin/orders');
    }

    public function test_a_role_part_the_store_lost_still_counts_when_handing_out_roles(): void
    {
        [$staff, $worker, $bigger] = $this->onStore('a', fn () => [
            $this->staffWith('staff.edit', 'staff.view', 'roles.edit', 'orders.view'), $this->staffWith('orders.view'), $this->roleWith('orders.view', 'funds.view')]);
        MerchantPermissionOverride::create(['merchant_id' => $this->storeA->id, 'permission' => 'funds.view', 'allowed' => false]);

        $this->actingAsAt('a', $staff)->post(self::A.'/admin/users/update', ['hidden_id' => $worker->id, 'name' => 'W', 'roles' => [$bigger->name]])
            ->assertSessionHasErrors('roles.0');
        $this->actingAsAt('a', $staff)->get(self::A."/admin/roles/{$bigger->id}/edit")->assertForbidden();
        $this->assertFalse($this->onStore('a', fn () => $worker->fresh()->hasRole($bigger->name)));
    }
}
