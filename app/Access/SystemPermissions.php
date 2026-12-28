<?php

namespace App\Access;

/**
 * What system staff can be allowed to do in the system admin panel (routes/platform.php), and
 * what each of its pages needs. Kept apart from the store list in PermissionCatalog: a store
 * role can never hold one of these. A system admin has all of them.
 */
class SystemPermissions
{
    private const ALL = [
        'platform.merchants.view' => 'View stores',
        'platform.merchants.manage' => 'Create and edit stores',
        'platform.domains.manage' => 'Add, remove and choose the domains of a store',
        'platform.access.manage' => 'Change plans and menu access of a store',
        'platform.subscriptions.manage' => 'Change subscription dates and lock or unlock a store',
        'platform.payments.view' => 'View payments',
        'platform.payments.approve' => 'Approve or reject payments',
        'platform.support.login' => 'Log in as a merchant for support',
        'platform.logs.view' => 'View the activity log',
        'platform.settings.manage' => 'Plans and platform settings',
        'platform.staff.manage' => 'Create and edit system accounts',
    ];

    /** Never given to system staff, whatever their row says. Who controls a domain of a store sees what its visitors send. */
    private const ADMIN_ONLY = ['platform.domains.manage', 'platform.settings.manage', 'platform.staff.manage'];

    /**
     * What each panel route needs: "guest" (before login), "any" (every system account) or a
     * permission. PanelAccess refuses a route that is not here.
     */
    private const ROUTES = [
        'guest' => [
            'platform.login', 'platform.login.store', 'platform.two-factor', 'platform.two-factor.store',
            'platform.two-factor.setup', 'platform.two-factor.confirm', 'platform.invitation.show', 'platform.invitation.store',
        ],
        'any' => ['platform.overview', 'platform.logout', 'platform.account', 'platform.account.password', 'platform.account.recovery-codes'],
        'platform.merchants.view' => ['platform.stores.index', 'platform.stores.show', 'platform.stores.subscription', 'platform.stores.staff'],
        'platform.merchants.manage' => [
            'platform.stores.create', 'platform.stores.store', 'platform.stores.update',
            'platform.stores.staff.store', 'platform.stores.staff.update', 'platform.stores.staff.link',
        ],
        'platform.domains.manage' => ['platform.stores.domains.store', 'platform.stores.domains.main', 'platform.stores.domains.destroy'],
        'platform.support.login' => ['platform.stores.support'],
        'platform.access.manage' => ['platform.stores.access', 'platform.stores.access.update', 'platform.stores.access.reset', 'platform.stores.plan'],
        'platform.subscriptions.manage' => ['platform.stores.periods.store', 'platform.stores.periods.update', 'platform.stores.suspend', 'platform.stores.reactivate'],
        'platform.payments.view' => ['platform.payments.index', 'platform.payments.show'],
        'platform.payments.approve' => ['platform.payments.approve', 'platform.payments.reject', 'platform.stores.payments.store'],
        'platform.logs.view' => ['platform.log'],
        'platform.settings.manage' => [
            'platform.settings', 'platform.settings.update',
            'platform.plans.index', 'platform.plans.create', 'platform.plans.store', 'platform.plans.edit', 'platform.plans.update',
        ],
        'platform.staff.manage' => [
            'platform.staff.index', 'platform.staff.create', 'platform.staff.store', 'platform.staff.edit', 'platform.staff.update',
            'platform.staff.link', 'platform.staff.reset-two-factor',
        ],
    ];

    /** "guest", "any" or a permission; null for a route that is not listed. */
    public static function forRoute(?string $name): ?string
    {
        foreach (self::ROUTES as $needs => $routes) {
            if (in_array($name, $routes, true)) {
                return $needs;
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function routeNames(): array
    {
        return array_merge(...array_values(self::ROUTES));
    }

    /** @return array<string, string> name => label, for the tick list of a staff account */
    public static function staffLabels(): array
    {
        return array_diff_key(self::ALL, array_flip(self::ADMIN_ONLY));
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::ALL);
    }

    public static function has(string $permission): bool
    {
        return isset(self::ALL[$permission]);
    }

    public static function isAdminOnly(string $permission): bool
    {
        return in_array($permission, self::ADMIN_ONLY, true);
    }

    /** @return list<string> */
    public static function staffNames(): array
    {
        return array_values(array_diff(self::names(), self::ADMIN_ONLY));
    }
}
