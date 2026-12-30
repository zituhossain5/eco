<?php

namespace App\Platform;

use App\Access\AccessControl;
use App\Models\Platform\Merchant;
use App\Models\User;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * The dashboard accounts of one store, read and changed from the system admin panel. Works on
 * the store's own connection and never makes that store the current one.
 */
class StoreAccounts
{
    public function __construct(private readonly MerchantContext $merchants, private readonly AccessControl $access, private readonly Activity $activity)
    {
    }

    /** @return Collection<int, User> with roles; the owners first */
    public function all(Merchant $merchant): Collection
    {
        return $this->users($merchant)->with('roles')->orderBy('id')->get()
            ->reject(fn (User $user) => $this->access->isRemovedAccount($user))
            ->sortBy(fn (User $user) => $this->access->isOwner($user) ? 0 : 1)->values();
    }

    /** @return Collection<int, Role> */
    public function roles(Merchant $merchant): Collection
    {
        return Role::on($this->merchants->connectionFor($merchant))->where('guard_name', 'admin')->orderBy('name')->get()
            ->reject(fn (Role $role) => in_array(strtolower($role->name), AccessControl::REMOVED_ROLES, true))->values();
    }

    public function find(Merchant $merchant, int $userId): User
    {
        return $this->users($merchant)->with('roles')->findOrFail($userId);
    }

    /** The owner account support works as: the one who set the store up, if still active. */
    public function mainOwner(Merchant $merchant): ?User
    {
        return $this->all($merchant)->first(fn (User $user) => $this->access->isActive($user) && $this->access->isOwner($user));
    }

    /** A new account without a usable password; the person chooses one with a link. */
    public function add(Merchant $merchant, string $name, string $email, int $roleId): User
    {
        $email = mb_strtolower(trim($email));

        return $this->changing($merchant, function () use ($merchant, $name, $email, $roleId) {
            $role = $this->role($merchant, $roleId);
            if ($this->users($merchant)->where('email', $email)->exists()) {
                throw new PlatformProblem('This store already has an account with this email.', 'email');
            }
            $user = $this->users($merchant)->make()->forceFill([
                'name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40)), 'status' => 1,
            ]);
            $user->save();
            $this->setRole($user, $role);
            $this->activity->record('staff.created', $merchant, $email, new: ['name' => $name, 'role' => $role->name]);

            return $user->load('roles');
        });
    }

    /** The form shows the first role. Only another choice replaces the roles; a person may have several. */
    public function update(Merchant $merchant, User $user, int $roleId, bool $active): void
    {
        $this->changing($merchant, function () use ($merchant, $user, $roleId, $active) {
            $user = $this->find($merchant, $user->getKey());
            $role = $this->role($merchant, $roleId);
            $newRole = $user->roles->first()?->getKey() !== $role->getKey();
            if ($newRole && $user->getKey() === 1 && strcasecmp($role->name, 'admin') !== 0) {
                throw new PlatformProblem('The first account of a store is always its owner. Switch it off instead.', 'role_id');
            }
            $old = ['role' => $user->roles->pluck('name')->implode(', '), 'active' => $this->access->isActive($user)];
            $new = ['role' => $newRole ? $role->name : $old['role'], 'active' => $active];
            if ($old === $new) {
                return;
            }

            $user->forceFill(['status' => $active ? 1 : 0])->save();
            if ($newRole) {
                $this->setRole($user, $role);
            }
            if ($this->mainOwner($merchant) === null) {
                throw new PlatformProblem('A store needs at least one active owner. Give another account the Admin role first.');
            }
            $this->activity->record('staff.updated', $merchant, $user->email, $old, $new);
        });
    }

    /** Two people changing accounts of one store wait for each other, so the last owner stays. */
    private function changing(Merchant $merchant, \Closure $change): mixed
    {
        return DB::connection('platform')->transaction(function () use ($merchant, $change) {
            SubscriptionManager::lock($merchant->getKey());

            return DB::connection($this->merchants->connectionFor($merchant))->transaction($change);
        });
    }

    private function role(Merchant $merchant, int $roleId): Role
    {
        return $this->roles($merchant)->firstWhere('id', $roleId) ?? throw new PlatformProblem('Choose one of the roles of this store.', 'role_id');
    }

    /** Plain rows: the permission package would look for the role in the current database. */
    private function setRole(User $user, Role $role): void
    {
        $holder = ['model_type' => $user->getMorphClass(), 'model_id' => $user->getKey()];
        $table = $user->getConnection()->table(config('permission.table_names.model_has_roles'));
        $table->clone()->where($holder)->delete();
        $table->clone()->insert($holder + ['role_id' => $role->getKey()]);
    }

    private function users(Merchant $merchant)
    {
        return User::on($this->merchants->connectionFor($merchant));
    }
}
