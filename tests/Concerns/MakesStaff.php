<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Staff accounts for permission tests, in whichever store is current. */
trait MakesStaff
{
    protected function owner(): User
    {
        return tap($this->account())->assignRole(Role::findOrCreate('Admin', 'admin'));
    }

    protected function staffWith(string ...$permissions): User
    {
        return tap($this->account())->assignRole($this->roleWith(...$permissions));
    }

    protected function roleWith(string ...$permissions): Role
    {
        $role = Role::create(['name' => 'Role '.Str::random(8), 'guard_name' => 'admin']);
        $role->syncPermissions(array_map(fn ($name) => Permission::findOrCreate($name, 'admin'), $permissions));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    protected function account(array $attributes = []): User
    {
        $user = new User;
        // User #1 always has full access, so a test account must never get that id.
        $user->forceFill($attributes + [
            'id' => max(1000, (int) User::max('id') + 1), 'name' => 'Staff', 'email' => Str::uuid().'@example.test',
            'password' => bcrypt('secret-pass'), 'status' => 1,
        ])->save();

        return $user;
    }
}
