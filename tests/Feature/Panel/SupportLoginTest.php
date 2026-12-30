<?php

namespace Tests\Feature\Panel;

use App\Models\Coupon;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\SupportLogin;
use App\Models\User;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** "Log in as merchant" (prompt §6): with a reason, a banner and a log; no passwords, no secrets. */
class SupportLoginTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesPanel, UsesTwoStores;

    private const SHOP = 'http://a.saas.test';

    private User $owner;

    private PlatformUser $helper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->onStore('a', function () {
            User::where('status', 1)->update(['status' => 0]); // the shared test database may hold accounts
            $this->owner = $this->owner();
            $this->owner->forceFill(['remember_token' => 'keep-me'])->save();
        });
        $this->helper = $this->systemUser('staff', ['platform.merchants.view', 'platform.support.login'], ['name' => 'Helper']);
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_it_needs_the_permission_a_reason_and_an_owner(): void
    {
        $this->onPanel($this->systemUser('staff', ['platform.merchants.view', 'platform.merchants.manage']))
            ->post($this->start(), ['reason' => 'Help'])->assertForbidden();

        $this->onPanel($this->helper)->get($this->panel("stores/{$this->storeA->id}"))->assertOk()->assertSee('Log in as merchant');
        $this->post($this->start(), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(0, SupportLogin::count());

        $this->onStore('a', fn () => $this->owner->forceFill(['status' => 0])->save());
        $this->onPanel($this->helper)->post($this->start(), ['reason' => 'Help'])->assertSessionHasErrors('problem');
    }

    public function test_the_link_works_once_for_two_minutes_and_in_its_own_store_only(): void
    {
        $link = $this->link();
        $this->assertStringStartsWith(self::SHOP.'/admin/support/', $link);
        $this->assertDatabaseMissing('support_logins', ['token_hash' => basename($link)], 'platform');

        $this->get(str_replace('//a.', '//b.', $link))->assertNotFound();
        $this->get($link)->assertRedirect(self::SHOP.'/admin/dashboard')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertAuthenticatedAs($this->owner, 'admin');
        $this->get($link)->assertNotFound();

        $late = $this->link();
        $this->travel(121)->seconds();
        $this->get($late)->assertNotFound();
    }

    public function test_a_banner_is_shown_and_everything_saved_is_logged_with_the_real_name(): void
    {
        $this->enter();
        $this->get(self::SHOP.'/admin/coupon/manage')->assertOk()->assertSee('Helper')->assertSee('Leave the store');
        $this->post(self::SHOP.'/admin/coupon/save', $this->coupon())->assertRedirect(self::SHOP.'/admin/coupon/manage');

        $this->assertEquals(['support.started', 'support.saved'], ActivityLog::orderBy('id')->pluck('action')->all());
        $this->assertSame('Printer does not work', ActivityLog::where('action', 'support.started')->sole()->new_values['reason']);
        foreach (ActivityLog::all() as $line) {
            $this->assertEquals([$this->storeA->id, 'system', $this->helper->id, 'Helper', true],
                [$line->merchant_id, $line->actor_type, $line->actor_id, $line->actor_name, $line->via_support]);
        }

        // An ordinary login has no banner and no such lines.
        $this->flushSession();
        $this->actingAsAt('a', $this->owner)->get(self::SHOP.'/admin/coupon/manage')->assertOk()->assertDontSee('Leave the store');
        $this->post(self::SHOP.'/admin/coupon/save', $this->coupon());
        $this->assertSame(1, ActivityLog::where('action', 'support.saved')->count());
    }

    public function test_passwords_secrets_accounts_and_payments_are_closed(): void
    {
        $this->enter();
        $pages = ['change_password', 'email_setting', 'paymentgeteway.manage', 'smsgeteway.manage', 'courierapi.manage', 'admin.facebook_capi.edit',
            'admin.fraud.index', 'admin.steadfast.settings', 'users.create', 'roles.create', 'admin.employees.create'];
        foreach ($pages as $page) {
            $this->get(self::SHOP.route($page, [], false))->assertForbidden()->assertSee('logged in as merchant');
        }
        $this->get(self::SHOP.route('users.edit', $this->owner->id, false))->assertForbidden();
        foreach (['new_password', 'admin.subscription.pay', 'customers.adminlog', 'users.store', 'users.update', 'roles.store'] as $route) {
            $this->post(self::SHOP.route($route, [], false), ['email' => 'mine@example.com'])->assertForbidden();
        }

        // Pages with an optional password or key open, but that field cannot be saved.
        foreach (['password' => 'new-secret-1', 'facebook_access_token' => 'EAAB', 'google' => ['client_secret' => 'x']] as $field => $value) {
            $this->post(self::SHOP.'/admin/coupon/save', $this->coupon() + [$field => $value])->assertForbidden();
        }
        $this->assertSame(0, $this->onStore('a', fn () => Coupon::where('code', 'SUPPORT10')->count()));
        $this->assertSame(0, ActivityLog::where('action', 'support.saved')->count());
    }

    /** Prompt §3: a system admin can override any role or staff permission in any store. */
    public function test_a_system_admin_may_change_roles_and_permissions_but_not_accounts(): void
    {
        [$worker, $role, $other] = $this->onStore('a', fn () => [$this->staffWith('orders.view'), $this->roleWith('products.view'), $this->owner()]);
        $this->helper = $this->systemUser('admin', [], ['name' => 'Boss']);
        $this->enter();

        $this->post(self::SHOP.route('roles.update', [], false), ['hidden_id' => $role->id, 'name' => $role->name, 'permission' => ['orders.view', 'settings.courier']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['orders.view', 'settings.courier'], $this->onStore('a', fn () => $role->fresh()->permissions->pluck('name')->all()));
        $line = ActivityLog::where('action', 'role.updated')->sole();
        $this->assertEquals(['Boss', true], [$line->actor_name, $line->via_support]);

        $this->get(self::SHOP.route('users.edit', $worker->id, false))->assertOk()->assertDontSee('name="email"', false)->assertDontSee('Send password link');
        $this->post(self::SHOP.route('users.update', [], false), [
            'hidden_id' => $worker->id, 'name' => 'Taken', 'email' => 'mine@example.com', 'status' => 0, 'roles' => [$role->name], 'permissions_sent' => 1, 'permissions' => ['orders.view', 'settings.courier', 'reports.orders'],
        ])->assertSessionHasNoErrors();
        $fresh = $this->onStore('a', fn () => User::with('roles', 'permissions')->find($worker->id));
        $this->assertSame(['Staff', $worker->email, 1, $role->name, 'reports.orders'],
            [$fresh->name, $fresh->email, (int) $fresh->status, $fresh->roles->sole()->name, $fresh->permissions->sole()->name]);

        // Buttons that would be refused are hidden, as for staff.
        $list = $this->get(self::SHOP.route('users.index', [], false))->assertOk()->assertSee('id="admin-access"', false);
        $list->assertSee(route('users.edit', $worker->id, false).'"', false)->assertDontSee(route('users.edit', $this->owner->id, false).'"', false);

        // Not the account the visit works as, no links, no new accounts.
        $this->get(self::SHOP.route('users.edit', $this->owner->id, false))->assertForbidden();
        $this->post(self::SHOP.route('users.update', [], false), ['hidden_id' => $this->owner->id, 'email' => 'mine@example.com'])->assertForbidden();
        $this->post(self::SHOP.route('users.update', [], false), ['hidden_id' => $other->id, 'email' => 'mine@example.com'])->assertSessionHasNoErrors();
        $this->assertSame($other->email, $this->onStore('a', fn () => $other->fresh()->email));
        $this->post(self::SHOP.route('users.link', [], false), ['hidden_id' => $worker->id])->assertForbidden();
        $this->post(self::SHOP.route('users.store', [], false), [])->assertForbidden();
        $this->post(self::SHOP.route('users.inactive', [], false), ['hidden_id' => $worker->id])->assertForbidden();
    }

    public function test_it_works_in_a_locked_store_while_the_store_stays_locked_for_others(): void
    {
        $this->period($this->storeA, '2026-01-01', '2026-06-30');
        $this->dhaka('2026-08-01 10:00:00');
        $this->enter();
        $this->get(self::SHOP.'/admin/coupon/manage')->assertOk();
        $this->post(self::SHOP.'/admin/coupon/save', $this->coupon())->assertRedirect(self::SHOP.'/admin/coupon/manage');
        $this->assertSame(1, $this->onStore('a', fn () => Coupon::where('code', 'SUPPORT10')->count()));
        $this->get(self::SHOP.route('change_password', [], false))->assertForbidden();

        $this->flushSession();
        $this->actingAsAt('a', $this->owner)->get(self::SHOP.'/admin/coupon/manage')->assertRedirect(self::SHOP.'/admin/subscription');
        $this->get(self::SHOP.'/')->assertStatus(503);
    }

    public function test_leaving_goes_back_to_the_panel_and_does_not_disturb_the_owner(): void
    {
        $this->enter();
        $this->post(self::SHOP.'/admin/support/leave')->assertRedirect($this->panel("stores/{$this->storeA->id}"));
        $this->assertGuest('admin');
        $this->assertNotNull(SupportLogin::sole()->ended_at);
        $this->assertSame('Helper', ActivityLog::where('action', 'support.ended')->sole()->actor_name);
        $this->assertSame('keep-me', $this->onStore('a', fn () => $this->owner->fresh()->remember_token));

        // The normal log out button does the same.
        $this->enter();
        $this->post(self::SHOP.'/logout')->assertRedirect($this->panel("stores/{$this->storeA->id}"));
        $this->assertGuest('admin');
        $this->assertSame('keep-me', $this->onStore('a', fn () => $this->owner->fresh()->remember_token));
    }

    public function test_it_ends_after_an_hour_or_when_the_system_account_is_stopped(): void
    {
        $this->enter();
        $this->travel(59)->minutes();
        $this->get(self::SHOP.'/admin/coupon/manage')->assertOk();
        $this->travel(2)->minutes();
        $this->get(self::SHOP.'/admin/coupon/manage')->assertRedirect(self::SHOP.'/login');
        $this->assertGuest('admin');
        $this->assertNotNull(SupportLogin::sole()->ended_at);

        foreach ([['is_active' => false], ['is_active' => true, 'permissions' => ['platform.merchants.view']]] as $change) {
            $this->helper->forceFill(['is_active' => true, 'permissions' => ['platform.support.login']])->save();
            $this->enter();
            $this->helper->forceFill($change)->save();
            $this->get(self::SHOP.'/admin/coupon/manage')->assertRedirect(self::SHOP.'/login');
            $this->assertGuest('admin');
        }

        // Also between making the link and opening it.
        $this->helper->forceFill(['is_active' => true, 'permissions' => ['platform.support.login']])->save();
        $link = $this->link();
        $this->helper->forceFill(['is_active' => false])->save();
        $this->get($link)->assertNotFound();
    }

    public function test_the_link_uses_the_platform_address_of_the_store(): void
    {
        $this->storeA->domains()->update(['is_primary' => false]);
        $this->storeA->domains()->create(['host' => 'shop-a.example.test', 'type' => 'custom', 'is_primary' => true]);
        $this->assertStringStartsWith(self::SHOP.'/admin/support/', $this->link());

        // A store without one uses its main domain.
        $this->storeA->domains()->where('host', 'a.saas.test')->delete();
        $this->assertStringStartsWith('http://shop-a.example.test/admin/support/', str_replace('https:', 'http:', $this->link()));
    }

    public function test_the_log_tells_saved_from_refused_and_failed(): void
    {
        $this->enter();
        $this->from(self::SHOP.'/admin/coupon/manage')->post(self::SHOP.'/admin/coupon/save', ['type' => 'flat'])->assertSessionHasErrors();
        $this->assertSame(['support.started'], ActivityLog::orderBy('id')->pluck('action')->all());

        Coupon::saved(fn () => throw new \RuntimeException('Broken after saving'));
        $this->post(self::SHOP.'/admin/coupon/save', $this->coupon())->assertStatus(500);
        $this->assertSame(['support.started', 'support.failed'], ActivityLog::orderBy('id')->pluck('action')->all());
    }

    public function test_logging_out_after_the_hour_does_not_disturb_the_owner(): void
    {
        $this->enter();
        $this->travel(61)->minutes();
        $this->post(self::SHOP.'/logout')->assertRedirect($this->panel("stores/{$this->storeA->id}"));
        $this->assertGuest('admin');
        $this->assertSame('keep-me', $this->onStore('a', fn () => $this->owner->fresh()->remember_token));
        $this->assertSame(1, ActivityLog::where('action', 'support.ended')->count());
    }

    public function test_a_security_reset_of_the_system_account_ends_its_visits(): void
    {
        foreach ([['password' => 'a-new-password'], ['two_factor_secret' => null, 'two_factor_confirmed_at' => null]] as $reset) {
            $this->enter();
            $unopened = $this->link();
            $this->enter();
            $this->helper->fresh()->forceFill($reset)->save();
            $this->get(self::SHOP.'/admin/coupon/manage')->assertRedirect(self::SHOP.'/login');
            $this->assertGuest('admin');
            $this->get($unopened)->assertNotFound();
            $this->helper->refresh();
        }
    }

    private function start(): string
    {
        return $this->panel("stores/{$this->storeA->id}/support");
    }

    private function link(): string
    {
        $this->flushSession();

        return (string) $this->onPanel($this->helper)->post($this->start(), ['reason' => 'Printer does not work'])
            ->assertSessionHasNoErrors()->headers->get('Location');
    }

    /** In store A as its owner. */
    private function enter(): void
    {
        $this->get($this->link())->assertRedirect(self::SHOP.'/admin/dashboard');
    }

    private function coupon(): array
    {
        return ['code' => 'SUPPORT10', 'type' => 'flat', 'value' => 10];
    }
}
