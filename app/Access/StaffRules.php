<?php

namespace App\Access;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who may change whom on the Staff and Roles screens. The store owner may change every role
 * and staff member; staff only those with no more access than they have, and never their own
 * role, the Admin role or an owner's account. Nobody can demote, deactivate or delete
 * themselves, so a store always keeps at least one active owner.
 */
class StaffRules
{
    public function __construct(private readonly AccessControl $access)
    {
    }

    /** Role names with a fixed meaning, which nobody can create or rename a role to. */
    public static function isReservedName(string $name): bool
    {
        return in_array(strtolower(trim($name)), ['admin', ...AccessControl::REMOVED_ROLES], true);
    }

    /** Roles shown on the screens: no old vendor/reseller roles, and "Admin" only to an owner. */
    public function visibleRoles(User $actor): Collection
    {
        return Role::with('permissions')->where('guard_name', 'admin')->orderBy('name')->get()
            ->reject(fn (Role $role) => in_array(strtolower($role->name), AccessControl::REMOVED_ROLES, true))
            ->filter(fn (Role $role) => ! $this->isAdminRole($role) || $this->access->isOwner($actor))->values();
    }

    /** Roles this person may give to somebody. */
    public function assignableRoles(User $actor): Collection
    {
        return $this->visibleRoles($actor)
            ->filter(fn (Role $role) => $this->isAdminRole($role) || $this->withinReach($actor, $role->permissions->pluck('name')))->values();
    }

    public function canChangeRole(User $actor, Role $role): bool
    {
        return $role->guard_name === 'admin'
            && ! self::isReservedName($role->name)
            && ! $actor->roles->contains('id', $role->id)
            && $this->withinReach($actor, $role->permissions->pluck('name'));
    }

    /** Edit, activate, deactivate or delete this account. Your own profile is a separate case. */
    public function canChangeUser(User $actor, User $target): bool
    {
        if ($actor->is($target) || $this->access->isRemovedAccount($target)) {
            return false;
        }
        if ($this->access->isOwner($actor)) {
            return true;
        }

        return ! $this->access->isOwner($target) && $this->withinReach($actor, $target->getAllPermissions()->pluck('name'));
    }

    /**
     * Saves the ticked permissions of a role. Rows the form does not show (old names, items
     * removed from the store, items this person may not give) stay as they were.
     */
    public function savePermissions(User $actor, Role $role, array $ticked): void
    {
        $offered = $this->access->grantableBy($actor);
        $this->sync($role, [...array_intersect($offered, $ticked), ...$role->permissions()->pluck('name')->diff($offered)]);
    }

    /**
     * Saves the tick list of a person, after their role. It shows everything they can do, so what
     * is ticked besides the role is given to them, and what the role has but is not ticked is
     * switched off for them. Rows the form does not show stay as they were.
     */
    public function savePersonalAccess(User $actor, User $user, array $ticked): void
    {
        $user = $user->fresh('roles.permissions');
        $offered = collect($this->access->grantableBy($actor));
        $ticked = $this->access->isOwner($user) ? $offered : $offered->intersect($ticked);
        $role = $user->roles->flatMap->permissions->pluck('name');

        $hidden = $user->permissions()->pluck('name')
            ->reject(fn (string $name) => $offered->contains(Str::after($name, AccessControl::OFF)));
        $off = $offered->intersect($role)->diff($ticked)->map(fn (string $name) => AccessControl::OFF.$name);
        $extra = $this->access->isOwner($user) ? [] : $ticked->diff($role);
        $this->sync($user, [...$extra, ...$off, ...$hidden]);
    }

    private function sync(Role|User $holder, array $names): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $holder->syncPermissions(array_map(fn (string $name) => Permission::findOrCreate($name, 'admin'), array_values(array_unique($names))));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function isAdminRole(Role $role): bool
    {
        return strcasecmp($role->name, 'admin') === 0;
    }

    /**
     * Everything on the list is something the person has too. Items the store lost at the moment
     * count as well: they work again as soon as the store gets them back.
     */
    private function withinReach(User $actor, Collection $names): bool
    {
        return $this->access->isOwner($actor)
            || $names->filter(fn (string $name) => PermissionCatalog::isGrantable($name))
                ->diff($this->access->held($actor))->isEmpty();
    }
}
