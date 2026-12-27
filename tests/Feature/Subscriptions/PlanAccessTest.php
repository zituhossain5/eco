<?php

namespace Tests\Feature\Subscriptions;

use App\Access\AccessControl;
use App\Access\PermissionCatalog;
use App\Models\Platform\MerchantPermissionOverride;
use App\Models\Product;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The plan decides what a store may use and how much (prompt §3 rules, §6 plan limits, §8 tests 4 and 5). */
class PlanAccessTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesTwoStores;

    private const COUPONS = 'http://a.saas.test/admin/coupon/manage';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->dhaka('2026-06-01 10:00');
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_a_plan_without_a_module_closes_it_for_everyone_and_giving_it_back_reopens_it(): void
    {
        $plan = $this->plan(['coupons.view', 'orders.view']);
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $plan->id]);
        [$owner, $staff] = $this->onStore('a', fn () => [$this->owner(), $this->staffWith('coupons.view')]);
        $this->actingAsAt('a', $owner)->get(self::COUPONS)->assertOk();
        $this->actingAsAt('a', $staff)->get(self::COUPONS)->assertOk();

        $plan->permissions()->where('permission', 'coupons.view')->delete();
        $this->actingAsAt('a', $owner)->get(self::COUPONS)->assertStatus(403);
        $this->actingAsAt('a', $staff)->get(self::COUPONS)->assertStatus(403);
        $this->actingAsAt('a', $owner)->get('http://a.saas.test/admin/subscription')->assertOk();

        $plan->permissions()->create(['permission' => 'coupons.view']);
        $this->actingAsAt('a', $staff)->get(self::COUPONS)->assertOk();
    }

    public function test_an_owner_cannot_give_a_role_something_the_plan_does_not_have(): void
    {
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $this->plan(['roles.view', 'roles.create', 'orders.view'])->id]);
        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()));

        $this->get('http://a.saas.test/admin/roles/create')->assertOk()->assertSee('orders.view')->assertDontSee('coupons.view');
        $this->post('http://a.saas.test/admin/roles/save', ['name' => 'Coupon person', 'permission' => ['coupons.view']])->assertSessionHasErrors();
    }

    public function test_single_items_are_added_to_and_removed_from_the_plan(): void
    {
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $this->plan(['coupons.view', 'orders.view'])->id]);
        $has = fn (string $permission) => $this->onStore('a', function () use ($permission) {
            request()->attributes->replace();

            return app(AccessControl::class)->storeAllows($permission);
        });

        $this->artisan('merchant:access', ['slug' => 'store-a', '--allow' => ['reviews.view'], '--remove' => ['coupons.*']])->assertSuccessful();
        $this->assertSame([true, false, true, false], array_map($has, ['reviews.view', 'coupons.view', 'orders.view', 'blog.view']));

        // Back to what the plan says: no leftover rows for things the plan already decides.
        $this->artisan('merchant:access', ['slug' => 'store-a', '--remove' => ['reviews.view'], '--allow' => ['coupons.*']])->assertSuccessful();
        $this->assertSame([false, true], array_map($has, ['reviews.view', 'coupons.view']));
        $this->assertFalse(MerchantPermissionOverride::where('permission', 'coupons.view')->exists());
        $this->assertTrue($has('coupons.create'), 'coupons.* also gave the actions the plan does not have');
    }

    public function test_no_plan_means_everything_except_server_tools(): void
    {
        $this->onStore('a', function () {
            foreach (PermissionCatalog::names() as $permission) {
                $this->assertSame(! PermissionCatalog::isSystem($permission), app(AccessControl::class)->storeAllows($permission), $permission);
            }
        });
    }

    public function test_the_plan_of_an_expired_store_still_decides_what_view_only_shows(): void
    {
        $this->storeA->update(['expired_access' => 'view_only']);
        $this->period($this->storeA, '2026-01-01', '2026-05-01', ['plan_id' => $this->plan(['orders.view'])->id]);

        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()))->get(self::COUPONS)->assertStatus(403);
    }

    public function test_staff_limit_counts_active_accounts_without_owners(): void
    {
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $this->plan(PermissionCatalog::storeNames(), ['max_staff' => 2])->id]);
        $this->onStore('a', function () {
            User::query()->where('status', 1)->update(['status' => 0]);
            $this->owner();
            $first = $this->staffWith('orders.view');
            $this->staffWith('orders.view');

            $this->assertLimit('2 staff', fn () => $this->account());
            $off = $this->account(['status' => 0]);
            $this->assertLimit('2 staff', fn () => $off->forceFill(['status' => 1])->save());

            // Editing somebody who already counts is fine, and a freed place can be used.
            $first->forceFill(['name' => 'Renamed'])->save();
            $first->forceFill(['status' => 0])->save();
            $off->forceFill(['status' => 1])->save();
            $this->assertSame(1, (int) $off->fresh()->status);
        });
    }

    public function test_the_staff_form_shows_the_limit_as_a_message(): void
    {
        [$owner, $role] = $this->onStore('a', fn () => [$this->owner(), $this->roleWith('orders.view')->name]);
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $this->plan(PermissionCatalog::storeNames(), ['max_staff' => 0])->id]);
        $before = $this->onStore('a', fn () => User::count());

        $this->actingAsAt('a', $owner)->from('http://a.saas.test/admin/users/create')->post('http://a.saas.test/admin/users/save', [
            'name' => 'New', 'email' => 'new@a.test', 'password' => 'long-enough', 'confirm-password' => 'long-enough', 'status' => 1, 'roles' => [$role],
            'image' => \Illuminate\Http\UploadedFile::fake()->image('p.jpg', 400, 400),
        ])->assertRedirect('http://a.saas.test/admin/users/create')->assertSessionHasErrors('limit');

        $this->assertSame($before, $this->onStore('a', fn () => User::count()));
    }

    public function test_product_limit_blocks_adding_and_keeps_what_is_there(): void
    {
        $existing = $this->onStore('a', fn () => Product::count());
        $plan = $this->plan(PermissionCatalog::storeNames(), ['max_products' => $existing + 1]);
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $plan->id]);

        $this->onStore('a', function () use ($plan) {
            $product = $this->makeProduct('One');
            $this->assertLimit('products', fn () => $this->makeProduct('Two', 'two', 'SKU-2'));

            // A smaller plan later: nothing is removed and editing still works.
            $plan->update(['max_products' => 0]);
            request()->attributes->replace();
            $product->update(['name' => 'One more name']);
            $this->assertSame('One more name', $product->fresh()->name);
        });
    }

    public function test_product_import_says_why_a_new_product_is_refused(): void
    {
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $this->plan(PermissionCatalog::storeNames(), ['max_products' => 0])->id]);

        $result = $this->onStore('a', fn () => (new \App\Services\ProductImport\ProductImporter(new \App\Services\ProductImport\ImportImages(sys_get_temp_dir()), [], null))
            ->import(['action' => 'create', 'sku' => 'IMP-1', 'fields' => ['name' => 'Tea'], 'auto' => [], 'lookups' => []]));

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('Your plan allows 0 products', $result['text']);
    }

    public function test_the_other_store_has_no_limit(): void
    {
        $this->period($this->storeA, '2026-01-01', null, ['plan_id' => $this->plan([], ['max_products' => 0, 'max_staff' => 0])->id]);

        $this->onStore('b', function () {
            $this->account();
            $this->assertSame('Free', $this->makeProduct('Free')->name);
        });
    }

    private function assertLimit(string $text, \Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($text, $e->getMessage());

            return;
        }
        $this->fail('The plan limit was not checked.');
    }
}
