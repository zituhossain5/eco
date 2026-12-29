<?php

namespace App\Access;

use App\Models\Platform\MerchantPermissionOverride;
use App\Models\User;
use App\Platform\MerchantContext;
use App\Platform\SupportSession;
use App\Subscriptions\CurrentStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Decides whether a store's staff account may do something. In order:
 *  1. the account is active;
 *  2. the store has the permission: its plan includes it, or system admin added or removed it
 *     for this one store;
 *  3. the store is not locked (App\Subscriptions\StoreStatus); an expired store may leave its
 *     owner the pages that only show something;
 *  4. the account is the store owner, or its role or personal permissions include it and it is
 *     not switched off for this one person (the OFF rows).
 *
 * "Log in as merchant" (App\Platform\SupportSession) also works in a locked store, but never has
 * the permissions that lead to passwords, keys and accounts.
 *
 * Every can(), @can and permission: check for a catalog permission ends here
 * (AuthServiceProvider), so nothing can skip a step. Store limits are read once per
 * request and never cached longer, so a change works on the next click.
 */
class AccessControl
{
    /**
     * "off:orders.view" as a personal permission: this person may not do it, also when the role
     * can. Kept as a row like any other personal permission, so no table had to change.
     */
    public const OFF = 'off:';

    private const REQUEST_KEY = 'access.store_overrides';

    public function __construct(private readonly MerchantContext $merchants, private readonly CurrentStore $store, private readonly SupportSession $support)
    {
    }

    public function allows(User $user, string $permission): bool
    {
        if (! $this->isActive($user) || $this->isRemovedAccount($user) || ! $this->storeAllows($permission) || $this->support->closesPermission($permission)) {
            return false;
        }

        if ($this->isLocked()) {
            return $this->store->isViewOnly() && $this->isOwner($user) && PermissionCatalog::isViewing($permission);
        }

        // Server tools and owner-only settings: no role can carry them.
        return $this->isOwner($user)
            || (PermissionCatalog::isGrantable($permission) && ! $user->permissions->contains('name', self::OFF.$permission)
                && $user->checkPermissionTo($permission, 'admin'));
    }

    /**
     * What an account has through its role and personally, without what is switched off for this
     * person. Also counts what the store lost at the moment: it works again when the store gets it back.
     *
     * @return Collection<int, string>
     */
    public function held(User $user): Collection
    {
        $names = $user->getAllPermissions()->pluck('name');

        return $names->reject(fn (string $name) => str_starts_with($name, self::OFF) || $names->contains(self::OFF.$name))->values();
    }

    /** Locked for the person who is asking: support keeps working in a locked store. */
    public function isLocked(): bool
    {
        return $this->store->isLocked() && $this->support->current() === null;
    }

    /** Whether the store may use a permission at all, whoever is asking. */
    public function storeAllows(string $permission): bool
    {
        if (! PermissionCatalog::has($permission)) {
            return false;
        }
        if (PermissionCatalog::isSystem($permission)) {
            return ! config('platform.enabled') || ($permission === 'system.backups' && $this->support->opensBackups());
        }

        if (($override = $this->storeOverrides()[$permission] ?? null) !== null) {
            return $override;
        }

        // No plan (or no platform): everything a store can have.
        $plan = $this->store->status()?->period?->plan;

        return $plan === null || $plan->includes($permission);
    }

    /** The store's own admin: the "Admin" role (user #1 has always had full access). */
    public function isOwner(User $user): bool
    {
        return (int) $user->getKey() === 1
            || $user->roles->contains(fn ($role) => $role->guard_name === 'admin' && strcasecmp($role->name, 'admin') === 0);
    }

    /** @return Collection<int, User> the active owner accounts of the current store (same rule as isOwner) */
    public function owners(): Collection
    {
        return User::where('status', 1)->where(fn ($query) => $query->whereKey(1)
            ->orWhereHas('roles', fn ($role) => $role->where('name', 'Admin')->where('guard_name', 'admin')))->get();
    }

    public function isActive(User $user): bool
    {
        return (int) $user->status === 1;
    }

    /** Old vendor and reseller accounts: those panels were removed and they are not staff. */
    public function isRemovedAccount(User $user): bool
    {
        if ($this->isOwner($user)) {
            return false;
        }

        return $user->roles->contains(fn ($role) => in_array(strtolower($role->name), self::REMOVED_ROLES, true))
            || ($user->roles->isEmpty() && in_array(strtolower((string) $user->role), self::REMOVED_ROLES, true));
    }

    public const REMOVED_ROLES = ['vendor', 'reseller'];

    /** @return list<string> what this account may hand to others: never more than it has itself */
    public function grantableBy(User $user): array
    {
        return array_values(array_filter(PermissionCatalog::names(),
            fn (string $permission) => PermissionCatalog::isGrantable($permission)
                // A system admin gives what the store has, also what the visit itself may not open.
                && ($this->allows($user, $permission) || ($this->support->isByAdmin() && $this->storeAllows($permission)))));
    }

    /**
     * A route with no entry in the catalog is refused for everyone.
     *
     * @param  bool  $reading  the request only asks for a page; a locked store never saves or exports anything
     */
    public function allowsRoute(User $user, ?string $routeName, bool $reading = true): bool
    {
        if ($this->support->closesRoute($routeName)) {
            return false;
        }
        if ($routeName !== null && in_array($routeName, PermissionCatalog::STORE_OWNER, true)) {
            return config('platform.enabled') && $this->isActive($user) && $this->isOwner($user);
        }
        if ($routeName !== null && in_array($routeName, PermissionCatalog::OWNER_PAGES, true)) {
            return config('platform.enabled') && $this->isActive($user) && $this->isOwner($user) && (! $this->isLocked() || $this->store->isViewOnly());
        }
        if (! $reading && $this->isLocked()) {
            return false;
        }
        if ($routeName !== null && in_array($routeName, PermissionCatalog::ANY_STAFF, true)) {
            return $this->isActive($user) && ! $this->isRemovedAccount($user) && ! $this->isLocked();
        }

        foreach (PermissionCatalog::forRoute($routeName) ?? [] as $permission) {
            if ($this->allows($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every dashboard route in matching order, for admin-access.js, which hides the buttons and
     * links this person cannot use. Only for show: the server checks every request again.
     *
     * @return list<array{0: list<string>, 1: string, 2: int}> [methods, uri, 1 open / 0 closed]
     */
    public function routeList(User $user): array
    {
        $list = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (PermissionCatalog::forRoute($name) !== null || in_array($name, [...PermissionCatalog::ANY_STAFF, ...PermissionCatalog::STORE_OWNER, ...PermissionCatalog::OWNER_PAGES], true)) {
                $methods = array_values(array_diff($route->methods(), ['HEAD']));
                $list[] = [$methods, $route->uri(), (int) $this->allowsRoute($user, $name, in_array('GET', $methods, true))];
            }
        }

        return $list;
    }

    /** The first page this account can open, for staff without the dashboard. */
    public function homeRoute(User $user): ?string
    {
        $pages = ['admin.dashboard', 'admin.orders.index', 'inhouse.products.index', 'admin.inventory.dashboard', 'purchases.index',
            'customers.index', 'admin.expenses.index', 'admin.fund.index', 'admin.blog.index', 'banners.index', 'change_password'];

        foreach ($pages as $page) {
            if ($this->allowsRoute($user, $page)) {
                return $page;
            }
        }

        return null;
    }

    /** @return array<string, bool> single items added (true) or removed (false) for this store */
    private function storeOverrides(): array
    {
        $merchant = $this->merchants->current();
        if (! config('platform.enabled') || $merchant === null) {
            return [];
        }

        $loaded = request()->attributes->get(self::REQUEST_KEY, []);
        if (! array_key_exists($merchant->getKey(), $loaded)) {
            $loaded[$merchant->getKey()] = MerchantPermissionOverride::query()
                ->where('merchant_id', $merchant->getKey())->pluck('allowed', 'permission')->all();
            request()->attributes->set(self::REQUEST_KEY, $loaded);
        }

        return $loaded[$merchant->getKey()];
    }
}
