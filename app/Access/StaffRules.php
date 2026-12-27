<?php

namespace App\Access;

use App\Models\User;
use Illuminate\Support\Collection;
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
     * Saves the ticked permissions on a role or a person. Rows the form does not show (old names,
     * items removed from the store, items this person may not give) stay as they were.
     */
    public function savePermissions(User $actor, Role|User $holder, array $ticked): void
    {
        $offered = $this->access->grantableBy($actor);
        $ticked = array_values(array_intersect($offered, $ticked));
        $hidden = $holder->permissions()->pluck('name')->diff($offered)->all();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $holder->syncPermissions(array_map(
            fn (string $name) => Permission::findOrCreate($name, 'admin'), [...$ticked, ...$hidden]
        ));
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
                ->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }
}
