<?php

namespace Tests\Feature\Staff;

use App\Models\Platform\ActivityLog;
use App\Models\User;
use App\Platform\Activity;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** What happens to the accounts of a store is written down, and its owner can read it (prompt §5, §6). */
class StoreActivityLogTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesPanel, UsesTwoStores;

    private const A = 'http://a.saas.test';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->owner = $this->onStore('a', fn () => $this->owner());
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_logins_right_wrong_and_switched_off(): void
    {
        $this->post(self::A.'/login', ['email' => $this->owner->email, 'password' => 'wrong-one']);
        $log = $this->lastLog();
        $this->assertSame(['staff.login_failed', 'guest', $this->owner->email, $this->storeA->id], [$log->action, $log->actor_type, $log->subject, $log->merchant_id]);

        $this->post(self::A.'/login', ['email' => $this->owner->email, 'password' => 'secret-pass']);
        $log = $this->lastLog();
        $this->assertSame(['staff.login', 'store', $this->owner->id, '127.0.0.1'], [$log->action, $log->actor_type, $log->actor_id, $log->ip]);

        Auth::forgetGuards();
        $this->flushSession();
        $off = $this->onStore('a', fn () => tap($this->staffWith('orders.view'))->update(['status' => 0]));
        $this->post(self::A.'/login', ['email' => $off->email, 'password' => 'secret-pass']);
        $log = $this->lastLog();
        $this->assertSame(['staff.login_failed', $off->email], [$log->action, $log->subject]);
        $this->assertStringNotContainsString('wrong-one', ActivityLog::all()->toJson());
        $this->assertStringNotContainsString('secret-pass', ActivityLog::all()->toJson());
    }

    /** The login form of the shop checks staff passwords too. It lets in only a role spelled "admin". */
    public function test_staff_logins_on_the_customer_form(): void
    {
        $signIn = fn (string $login, string $password) => $this->from(self::A.'/customer/login')->post(self::A.'/customer/signin', ['login' => $login, 'password' => $password]);
        $count = ActivityLog::count();
        $signIn('customer@shop.test', 'secret-pass');
        $this->assertSame($count, ActivityLog::count(), 'not a staff account');

        $signIn($this->owner->email, 'wrong-one');
        $this->assertSame(['staff.login_failed', $this->owner->email], [$this->lastLog()->action, $this->lastLog()->subject]);

        $count = ActivityLog::count();
        $signIn($this->owner->email, 'secret-pass')->assertRedirect(self::A.'/customer/login');
        $this->assertSame([$count + 1, 'staff.login_failed'], [ActivityLog::count(), $this->lastLog()->action]);

        $this->onStore('a', fn () => Role::findByName('Admin', 'admin')->update(['name' => 'admin']));
        $signIn($this->owner->email, 'secret-pass')->assertRedirect(self::A.'/admin/dashboard');
        $this->assertSame(['staff.login', $this->owner->id], [$this->lastLog()->action, $this->lastLog()->actor_id]);
    }

    public function test_roles_made_changed_and_deleted(): void
    {
        $this->asOwner()->post(self::A.'/admin/roles/save', ['name' => 'Packer', 'permission' => ['orders.view', 'products.view']])->assertSessionHasNoErrors();
        $log = $this->lastLog();
        $this->assertSame(['role.created', 'Packer', $this->owner->id], [$log->action, $log->subject, $log->actor_id]);
        $this->assertEqualsCanonicalizing(['orders.view', 'products.view'], $log->new_values['permissions']);

        $role = $this->onStore('a', fn () => Role::findByName('Packer', 'admin'));
        $this->asOwner()->post(self::A.'/admin/roles/update', ['hidden_id' => $role->id, 'name' => 'Packing', 'permission' => ['orders.view', 'orders.edit']])->assertSessionHasNoErrors();
        $log = $this->lastLog();
        $this->assertSame('role.updated', $log->action);
        $this->assertEquals(['name' => 'Packer'], $log->old_values);
        $this->assertEquals(['name' => 'Packing', 'added' => ['orders.edit'], 'removed' => ['products.view']], $log->new_values);

        $count = ActivityLog::count();
        $this->post(self::A.'/admin/roles/update', ['hidden_id' => $role->id, 'name' => 'Packing', 'permission' => ['orders.view', 'orders.edit']])->assertSessionHasNoErrors();
        $this->assertSame($count, ActivityLog::count(), 'nothing changed');

        $this->post(self::A.'/admin/roles/destroy', ['hidden_id' => $role->id]);
        $this->assertSame(['role.deleted', 'Packing'], [$this->lastLog()->action, $this->lastLog()->subject]);
    }

    public function test_changes_to_an_account(): void
    {
        [$worker, $role] = $this->onStore('a', fn () => [$this->staffWith('orders.view'), $this->roleWith('products.view')]);
        $before = $this->onStore('a', fn () => $worker->roles->first()->name);
        $this->asOwner()->post(self::A.'/admin/users/update', [
            'hidden_id' => $worker->id, 'name' => 'New Name', 'email' => 'moved@shop.test', 'roles' => [$role->name], 'permissions_sent' => 1, 'permissions' => ['reports.orders'],
        ])->assertSessionHasNoErrors();
        $log = $this->lastLog();
        $this->assertSame(['staff.updated', 'moved@shop.test'], [$log->action, $log->subject]);
        $this->assertEquals(['name' => 'Staff', 'email' => $worker->email, 'role' => $before, 'not_allowed' => []], $log->old_values);
        $this->assertEquals(['name' => 'New Name', 'email' => 'moved@shop.test', 'role' => $role->name, 'not_allowed' => ['products.view'], 'added' => ['reports.orders']], $log->new_values);

        $this->post(self::A.'/admin/users/inactive', ['hidden_id' => $worker->id]);
        $this->assertEquals([['active' => true], ['active' => false]], [$this->lastLog()->old_values, $this->lastLog()->new_values]);
        $this->post(self::A.'/admin/users/active', ['hidden_id' => $worker->id]);
        $this->assertEquals(['active' => true], $this->lastLog()->new_values);
    }

    public function test_a_changed_password_is_logged_without_the_password(): void
    {
        $this->asOwner()->post(self::A.'/admin/new-password', ['old_password' => 'secret-pass', 'new_password' => 'mine-again-1', 'confirm_password' => 'mine-again-1']);
        $this->assertSame(['staff.password_changed', $this->owner->email, $this->owner->id], [$this->lastLog()->action, $this->lastLog()->subject, $this->lastLog()->actor_id]);

        $token = $this->onStore('a', fn () => Password::broker('admins')->createToken($this->owner->fresh()));
        Auth::forgetGuards();
        $this->flushSession();
        $this->post(self::A.'/admin/reset-password', ['token' => $token, 'email' => $this->owner->email, 'password' => 'by-email-22', 'password_confirmation' => 'by-email-22'])->assertSessionHasNoErrors();
        $this->assertSame(['staff.password_changed', 2], [$this->lastLog()->action, ActivityLog::where('action', 'staff.password_changed')->count()]);
        $this->assertDoesNotMatchRegularExpression('/mine-again|by-email/', ActivityLog::all()->toJson());
    }

    public function test_the_owner_reads_only_the_lines_of_their_own_store(): void
    {
        $activity = app(Activity::class);
        $activity->record('role.created', $this->storeA, 'Role of A', new: ['permissions' => ['orders.view']]);
        $activity->record('role.created', $this->storeB, 'Role of B');
        $activity->record('system.login', null, 'boss@system.test');

        $this->asOwner()->get(self::A.'/admin/activity-log')->assertOk()->assertSee('Role of A')->assertSee('Role created')
            ->assertSee(\App\Access\PermissionCatalog::label('orders.view'))->assertDontSee('Role of B')->assertDontSee('boss@system.test');
        $this->get(self::A.'/admin/activity-log?store='.$this->storeB->id)->assertOk()->assertDontSee('Role of B');
    }

    public function test_the_company_stays_the_platform_team(): void
    {
        $system = $this->systemUser('admin', [], ['name' => 'Karim Secretname']);
        $this->onPanel($system)->post($this->panel("stores/{$this->storeA->id}/suspend"), ['reason' => 'Bounced cheque again'])->assertSessionHasNoErrors();
        app(SubscriptionManager::class)->reactivate($this->storeA->fresh());
        $period = $this->storeA->subscriptions()->first();
        app(SubscriptionManager::class)->correct($period, ['ends_on' => '2030-01-31'], 'Friend of the boss');
        app(Activity::class)->record('support.started', $this->storeA, $this->owner->email, new: ['reason' => 'You asked for help'], actor: $system, viaSupport: true);

        $page = $this->asOwner()->get(self::A.'/admin/activity-log')->assertOk()->assertSee('Platform team')->assertSee('<td>Store suspended', false)->assertSee('2030-01-31')->assertSee('You asked for help');
        $page->assertDontSee('Secretname')->assertDontSee('Bounced cheque')->assertDontSee('Friend of the boss')->assertDontSee('127.0.0.1');
        // The search box does not give the name away either.
        $this->get(self::A.'/admin/activity-log?who=Secretname')->assertOk()->assertSee('Nothing yet')->assertDontSee('<td>Store suspended', false);
    }

    public function test_the_list_can_be_filtered(): void
    {
        $activity = app(Activity::class);
        $this->travelTo('2026-05-01 10:00');
        $activity->record('role.created', $this->storeA, 'Old role');
        $this->travelTo('2026-06-01 10:00');
        $activity->record('role.deleted', $this->storeA, 'New role');
        $this->asOwner()->get(self::A.'/admin/activity-log?action=role.deleted')->assertSee('New role')->assertDontSee('Old role');
        $this->get(self::A.'/admin/activity-log?from=2026-04-30&to=2026-05-02')->assertSee('Old role')->assertDontSee('New role');
        $this->get(self::A.'/admin/activity-log?action[]=x&from=never&who[]=1')->assertOk()->assertSee('New role');
    }

    public function test_only_the_owner_opens_it_and_not_in_a_closed_store(): void
    {
        $everything = $this->onStore('a', fn () => $this->staffWith(...\App\Access\PermissionCatalog::storeNames()));
        $this->actingAsAt('a', $everything)->get(self::A.'/admin/activity-log')->assertForbidden();
        $this->asOwner()->get(self::A.'/admin/coupon/manage')->assertOk()->assertSee('/admin/activity-log');
        $this->post(self::A.'/admin/activity-log')->assertStatus(405);

        $this->period($this->storeA, '2020-01-01', '2020-12-31');
        $this->storeA->update(['expired_access' => 'view_only']);
        $this->asOwner()->get(self::A.'/admin/activity-log')->assertOk();
        $this->storeA->update(['expired_access' => 'closed']);
        $this->asOwner()->get(self::A.'/admin/activity-log')->assertRedirect();
    }

    private function asOwner(): static
    {
        return $this->actingAsAt('a', $this->onStore('a', fn () => User::find($this->owner->id)));
    }

    private function lastLog(): ActivityLog
    {
        return ActivityLog::orderByDesc('id')->firstOrFail();
    }
}
