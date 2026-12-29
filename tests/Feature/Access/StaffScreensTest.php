<?php

namespace Tests\Feature\Access;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStaff;
use Tests\TestCase;

/** Role and staff screens: nobody hands out, or takes over, more than they have (prompt §3 rules; §8 test 4). */
class StaffScreensTest extends TestCase
{
    use DatabaseTransactions, MakesStaff;

    public function test_role_form_lists_only_what_the_person_has_themselves(): void
    {
        $this->actingAs($this->staffWith('roles.create', 'roles.view', 'orders.view', 'orders.edit'), 'admin');

        $this->get(route('roles.create'))->assertOk()
            ->assertSee('value="orders.view"', false)->assertSee('value="orders.edit"', false)
            ->assertDontSee('value="orders.delete"', false)->assertDontSee('value="funds.view"', false)->assertDontSee('system.');
    }

    public function test_server_refuses_a_permission_the_person_does_not_have(): void
    {
        $this->actingAs($this->staffWith('roles.create', 'orders.view'), 'admin');

        foreach (['funds.view', 'system.backups', 'no.such'] as $extra) {
            $this->post(route('roles.store'), ['name' => 'Too Much', 'permission' => ['orders.view', $extra]])->assertSessionHasErrors();
            $this->assertFalse(Role::where('name', 'Too Much')->exists());
        }
        $this->post(route('roles.store'), ['name' => 'Just Right', 'permission' => ['orders.view']])->assertSessionHasNoErrors();
        $this->assertSame(['orders.view'], Role::findByName('Just Right', 'admin')->permissions->pluck('name')->all());
    }

    public function test_reserved_role_names_are_refused(): void
    {
        $this->actingAs($this->owner(), 'admin');
        foreach (['Admin', 'admin', 'ADMIN ', 'vendor', 'Reseller'] as $name) {
            $this->post(route('roles.store'), ['name' => $name, 'permission' => ['orders.view']])->assertSessionHasErrors('name');
        }
        $role = $this->roleWith('orders.view');
        $this->post(route('roles.update'), ['hidden_id' => $role->id, 'name' => 'admin', 'permission' => ['orders.view']])->assertSessionHasErrors('name');
    }

    public function test_staff_cannot_edit_their_own_role_a_bigger_role_or_the_admin_role(): void
    {
        $staff = $this->staffWith('roles.view', 'roles.edit', 'roles.delete', 'orders.view');
        $bigger = $this->roleWith('orders.view', 'funds.view');
        $smaller = $this->roleWith('orders.view');
        $admin = Role::findOrCreate('Admin', 'admin');
        $removed = Role::findOrCreate('vendor', 'admin');
        $this->actingAs($staff, 'admin');

        foreach ([$staff->roles->first(), $bigger, $admin, $removed] as $role) {
            $before = $role->permissions()->pluck('name')->all();
            $this->get(route('roles.edit', $role->id))->assertForbidden();
            $this->post(route('roles.update'), ['hidden_id' => $role->id, 'name' => 'Taken', 'permission' => ['orders.view']])->assertForbidden();
            $this->post(route('roles.destroy'), ['hidden_id' => $role->id])->assertForbidden();
            $this->assertSame([$role->name, $before], [$role->fresh()->name, $role->permissions()->pluck('name')->all()]);
        }

        $this->post(route('roles.update'), ['hidden_id' => $smaller->id, 'name' => 'Renamed', 'permission' => ['orders.view']])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $smaller->fresh()->name);
    }

    public function test_saving_a_role_keeps_the_rows_the_form_does_not_show(): void
    {
        $role = $this->roleWith('order-list', 'orders.view', 'orders.edit');
        $this->actingAs($this->owner(), 'admin')
            ->post(route('roles.update'), ['hidden_id' => $role->id, 'name' => $role->name, 'permission' => ['orders.view', 'products.view']])
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['order-list', 'orders.view', 'products.view'], $role->permissions()->pluck('name')->all());
    }

    public function test_a_role_in_use_is_not_deleted(): void
    {
        $role = $this->staffWith('orders.view')->roles->first();
        $unused = $this->roleWith('orders.view');
        $this->actingAs($this->owner(), 'admin');

        $this->post(route('roles.destroy'), ['hidden_id' => $role->id]);
        $this->post(route('roles.destroy'), ['hidden_id' => $unused->id]);

        $this->assertNotNull($role->fresh());
        $this->assertNull($unused->fresh());
    }

    public function test_new_staff_get_only_the_validated_fields(): void
    {
        $role = $this->roleWith('orders.view');
        $email = Str::uuid().'@example.test';
        $this->actingAs($this->owner(), 'admin')->post(route('users.store'), [
            'name' => 'New Person', 'email' => $email, 'password' => 'long-enough', 'confirm-password' => 'long-enough',
            'roles' => [$role->name], 'status' => 1, 'image' => UploadedFile::fake()->image('p.jpg', 400, 400),
            'role' => 'vendor', 'vendor_id' => 9, 'wallet_balance' => 5000,
        ])->assertSessionHasNoErrors();

        $user = User::where('email', $email)->firstOrFail();
        $this->beforeApplicationDestroyed(fn () => @unlink(base_path($user->image)));
        $this->assertNotSame('vendor', $user->role);
        $this->assertNull($user->vendor_id);
        $this->assertEquals(0, $user->wallet_balance);
        $this->assertTrue($user->can('orders.view'));
        $this->assertTrue(Hash::check('long-enough', $user->password));
    }

    public function test_staff_cannot_give_admin_or_a_bigger_role_and_never_touch_owners(): void
    {
        $owner = $this->owner();
        $worker = $this->staffWith('orders.view');
        $strong = $this->staffWith('orders.view', 'funds.view');
        $bigger = $this->roleWith('funds.view');
        $removed = Role::findOrCreate('reseller', 'admin');
        $this->actingAs($this->staffWith('staff.view', 'staff.edit', 'staff.deactivate', 'orders.view'), 'admin');

        foreach (['Admin', $bigger->name, $removed->name] as $role) {
            $this->post(route('users.update'), ['hidden_id' => $worker->id, 'name' => 'X', 'roles' => [$role]])->assertSessionHasErrors();
        }
        $this->post(route('users.update'), ['hidden_id' => $worker->id, 'name' => 'X', 'permissions_sent' => 1, 'permissions' => ['funds.view']])->assertSessionHasErrors();
        $this->assertFalse($worker->fresh()->can('funds.view'));

        foreach ([$owner, $strong] as $target) {
            $this->get(route('users.edit', $target->id))->assertForbidden();
            $this->post(route('users.update'), ['hidden_id' => $target->id, 'name' => 'Taken', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertForbidden();
            $this->post(route('users.inactive'), ['hidden_id' => $target->id])->assertForbidden();
            $this->assertSame([1, 'Staff'], [(int) $target->fresh()->status, $target->fresh()->name]);
        }
        $this->get(route('users.index'))->assertOk()->assertDontSee($owner->email)->assertSee($worker->email);
    }

    public function test_personal_permissions_come_with_the_role_and_keep_hidden_rows(): void
    {
        $worker = $this->staffWith('orders.view');
        $worker->givePermissionTo(Permission::findOrCreate('blog-create', 'admin'));
        $this->actingAs($this->owner(), 'admin')->post(route('users.update'), [
            'hidden_id' => $worker->id, 'name' => 'Worker', 'permissions_sent' => 1, 'permissions' => ['orders.view', 'products.view'],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($worker->fresh()->can('products.view'));
        $this->assertEqualsCanonicalizing(['blog-create', 'products.view'], $worker->fresh()->permissions->pluck('name')->all());

        // A form without the list (own profile, older page) changes nothing.
        $this->post(route('users.update'), ['hidden_id' => $worker->id, 'name' => 'Worker'])->assertSessionHasNoErrors();
        $this->assertTrue($worker->fresh()->can('products.view'));
    }

    public function test_the_last_admin_cannot_be_demoted_or_deactivated(): void
    {
        User::query()->update(['status' => 0]);
        $owner = $this->owner();
        $role = $this->roleWith('orders.view');
        $second = $this->owner();
        $this->actingAs($second, 'admin');

        $this->post(route('users.inactive'), ['hidden_id' => $owner->id])->assertSessionMissing('errors');
        $this->assertSame(0, (int) $owner->fresh()->status);

        // $second is now the last one; nobody (not even themselves) can remove them.
        $this->post(route('users.inactive'), ['hidden_id' => $second->id])->assertForbidden();
        $this->post(route('users.update'), ['hidden_id' => $second->id, 'name' => 'S', 'roles' => [$role->name], 'status' => 0]);
        $this->assertTrue($second->fresh()->hasRole('Admin'));
        $this->assertSame(1, (int) $second->fresh()->status);
    }

    public function test_deactivated_and_removed_accounts_cannot_log_in(): void
    {
        $inactive = $this->staffWith('orders.view');
        $inactive->forceFill(['status' => 0])->save();
        $vendor = tap($this->account())->assignRole(Role::findOrCreate('vendor', 'admin'));

        foreach ([$inactive, $vendor] as $user) {
            $this->post(route('login'), ['email' => $user->email, 'password' => 'secret-pass']);
            $this->assertGuest('admin');
        }
        $active = $this->staffWith('orders.view');
        $this->post(route('login'), ['email' => $active->email, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($active, 'admin');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.orders.index'));
    }

    public function test_employee_form_follows_the_same_rules_and_sets_no_known_password(): void
    {
        $small = $this->roleWith('orders.view');
        $bigger = $this->roleWith('orders.view', 'funds.view');
        $admin = Role::findOrCreate('Admin', 'admin');
        $form = fn (Role $role) => ['name' => 'Employee', 'email' => Str::uuid().'@example.test', 'joining_date' => '2026-12-01',
            'basic_salary' => 1000, 'create_user' => 1, 'user_role' => $role->id];

        // Without permission to add staff the form cannot make a login at all.
        $hr = $this->staffWith('hr_employees.edit', 'hr_employees.view', 'orders.view');
        $this->actingAs($hr, 'admin')->get(route('admin.employees.create'))->assertOk()->assertDontSee('name="user_role"', false);
        $this->post(route('admin.employees.store'), $data = $form($small))->assertSessionHasErrors('user_role');
        $this->assertFalse(User::where('email', $data['email'])->exists());

        $this->actingAs($this->staffWith('hr_employees.edit', 'hr_employees.view', 'staff.create', 'orders.view'), 'admin');
        foreach ([$bigger, $admin] as $role) {
            $this->post(route('admin.employees.store'), $data = $form($role))->assertSessionHasErrors('user_role');
            $this->assertFalse(User::where('email', $data['email'])->exists());
        }

        $this->post(route('admin.employees.store'), $data = $form($small))->assertSessionHasNoErrors();
        $user = User::where('email', $data['email'])->firstOrFail();
        $this->assertTrue($user->hasRole($small->name));
        $this->assertFalse(Hash::check('password123', $user->password));
    }

    /** Without the platform there is no log and there are no one-time links, so a password is typed as before. */
    public function test_without_the_platform_staff_are_made_with_a_password_and_nothing_is_logged(): void
    {
        $lines = \App\Models\Platform\ActivityLog::count();
        $worker = $this->staffWith('orders.view');
        $this->actingAs($this->owner(), 'admin')->get(route('users.create'))->assertOk()->assertSee('name="password"', false);
        $this->get(route('users.edit', $worker->id))->assertOk()->assertSee('name="password"', false)->assertDontSee('Send password link');
        $this->get(route('users.index'))->assertOk()->assertDontSee('Send password link');
        $this->post(route('users.link'), ['hidden_id' => $worker->id])->assertNotFound();
        $this->post(route('users.update'), ['hidden_id' => $worker->id, 'name' => 'New', 'password' => 'typed-here', 'password_confirmation' => 'typed-here'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('typed-here', $worker->fresh()->password));
        $this->post(route('roles.store'), ['name' => 'Packer', 'permission' => ['orders.view']])->assertSessionHasNoErrors();
        $this->get('/admin/activity-log')->assertForbidden();
        $this->assertSame($lines, \App\Models\Platform\ActivityLog::count());
    }

    public function test_deactivating_needs_its_own_permission_on_the_edit_form_too(): void
    {
        $worker = $this->staffWith('orders.view');
        $this->actingAs($this->staffWith('staff.view', 'staff.edit', 'orders.view'), 'admin');
        $this->post(route('users.update'), ['hidden_id' => $worker->id, 'name' => 'Renamed', 'status' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['Renamed', 1], [$worker->fresh()->name, (int) $worker->fresh()->status]);

        $this->actingAs($this->staffWith('staff.view', 'staff.edit', 'staff.deactivate', 'orders.view'), 'admin');
        $this->post(route('users.update'), ['hidden_id' => $worker->id, 'name' => 'Renamed', 'status' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $worker->fresh()->status);
    }

    /** Who controls the mail server receives the owner's password reset mail. */
    public function test_mail_server_settings_stay_with_the_owner(): void
    {
        $this->actingAs($this->staffWith('settings.email', 'settings.general', 'roles.create'), 'admin');
        $this->get(route('email_setting'))->assertForbidden();
        $this->assertFalse(auth('admin')->user()->can('settings.email'));

        $owner = $this->owner();
        $this->assertTrue($owner->can('settings.email'));
        $this->actingAs($owner, 'admin')->get(route('roles.create'))->assertOk()->assertDontSee('value="settings.email"', false);
        $this->post(route('roles.store'), ['name' => 'Mailer', 'permission' => ['settings.email']])->assertSessionHasErrors();
        $this->assertNotContains('settings.email', \App\Access\StoreRoles::OLD_NAMES['email-setting-list'] ?? []);
    }
}
