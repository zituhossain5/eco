<?php

namespace Tests\Feature\Platform;

use App\Access\SystemPermissions;
use App\Models\Platform\PlatformUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** System admin and system staff: their own table and login, never a store account (prompt §2, §8 test 13). */
class SystemAccountsTest extends TestCase
{
    use MakesStaff, UsesTwoStores;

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

    public function test_a_store_owner_cannot_log_in_as_a_system_account(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());

        $this->assertFalse(Auth::guard('platform')->attempt(['email' => $owner->email, 'password' => 'secret-pass']));
        $this->actingAsAt('a', $owner);
        $this->assertTrue(Auth::guard('platform')->guest());
        foreach (SystemPermissions::names() as $permission) {
            $this->assertFalse($owner->can($permission), $permission);
        }
    }

    public function test_a_store_role_cannot_carry_a_system_permission(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());
        $this->actingAsAt('a', $owner)->post('http://a.saas.test/admin/roles/save', ['name' => 'Sneaky', 'permission' => ['platform.merchants.manage']])
            ->assertSessionHasErrors();

        // Even a row written straight into the store's database opens nothing.
        $staff = $this->onStore('a', fn () => $this->staffWith('platform.merchants.manage'));
        $this->assertTrue($this->onStore('a', fn () => Permission::where('name', 'platform.merchants.manage')->exists()));
        $this->assertFalse($staff->can('platform.merchants.manage'));
    }

    public function test_a_system_account_is_not_a_store_account(): void
    {
        $system = $this->systemUser('admin');
        $this->assertTrue(Auth::guard('platform')->attempt(['email' => $system->email, 'password' => 'system-secret']));

        $this->assertFalse($system->can('orders.view'));
        $this->get('http://a.saas.test/admin/orders')->assertRedirect();
        $this->assertFalse($this->onStore('a', fn () => Auth::guard('admin')->attempt(['email' => $system->email, 'password' => 'system-secret'])));
    }

    public function test_system_staff_have_only_what_they_were_given_and_admins_have_all(): void
    {
        $staff = $this->systemUser('staff', ['platform.payments.view', 'orders.view', 'platform.no_such']);
        $admin = $this->systemUser('admin');

        $this->assertTrue($staff->can('platform.payments.view'));
        foreach (['platform.payments.approve', 'platform.staff.manage', 'platform.no_such', 'orders.view'] as $permission) {
            $this->assertFalse($staff->can($permission), $permission);
        }
        foreach (SystemPermissions::names() as $permission) {
            $this->assertTrue(Gate::forUser($admin)->allows($permission), $permission);
        }

        // Managing system accounts stays with system admins, even if a row says otherwise.
        $staff->forceFill(['permissions' => ['platform.staff.manage']])->save();
        $this->assertFalse($staff->fresh()->can('platform.staff.manage'));

        $admin->forceFill(['is_active' => false])->save();
        $this->assertFalse($admin->fresh()->can('platform.merchants.view'));
    }

    public function test_role_permissions_and_status_cannot_be_mass_assigned(): void
    {
        $user = new PlatformUser(['name' => 'N', 'email' => 'n@example.test', 'role' => 'admin', 'permissions' => ['platform.payments.view'], 'is_active' => true]);

        $this->assertSame(['name' => 'N', 'email' => 'n@example.test'], $user->getAttributes());
    }

    public function test_command_creates_an_account_with_a_hashed_password(): void
    {
        $this->artisan('platform:user-create', ['email' => 'Boss@Example.test', '--name' => 'Boss', '--role' => 'admin'])
            ->expectsQuestion('Password (at least 10 characters)', 'a-long-password')
            ->expectsQuestion('Same password again', 'a-long-password')->assertSuccessful();

        $boss = PlatformUser::where('email', 'boss@example.test')->firstOrFail();
        $this->assertSame(['Boss', 'admin', true], [$boss->name, $boss->role, $boss->is_active]);
        $this->assertTrue(Hash::check('a-long-password', $boss->password));
        $this->assertArrayNotHasKey('password', $boss->toArray());
        $line = DB::connection('platform')->table('activity_logs')->sole();
        $this->assertSame(['system.created', 'boss@example.test', 'command'], [$line->action, $line->subject, $line->actor_type]);
    }

    public function test_command_refuses_bad_input_and_saves_nothing(): void
    {
        $this->artisan('platform:user-create', ['email' => 'x@example.test', '--name' => 'X', '--role' => 'owner'])->assertFailed();
        $this->artisan('platform:user-create', ['email' => 'x@example.test', '--name' => 'X', '--permission' => ['orders.view']])->assertFailed();
        $this->artisan('platform:user-create', ['email' => 'x@example.test', '--name' => 'X'])
            ->expectsQuestion('Password (at least 10 characters)', 'short')
            ->expectsQuestion('Same password again', 'short')->assertFailed();

        $this->assertSame(0, DB::connection('platform')->table('platform_users')->count());
    }

    private function systemUser(string $role, array $permissions = []): PlatformUser
    {
        $user = new PlatformUser;
        $user->forceFill([
            'name' => 'System', 'email' => uniqid().'@system.test', 'password' => 'system-secret',
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ])->save();

        return $user;
    }
}
