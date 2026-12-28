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
        'platform.access.manage' => 'Change plans and menu access of a store',
        'platform.subscriptions.manage' => 'Change subscription dates and lock or unlock a store',
        'platform.payments.view' => 'View payments',
        'platform.payments.approve' => 'Approve or reject payments',
        'platform.support.login' => 'Log in as a merchant for support',
        'platform.logs.view' => 'View the activity log',
        'platform.settings.manage' => 'Platform settings and server tools',
        'platform.staff.manage' => 'Create and edit system accounts',
    ];

    /** Never given to system staff, whatever their row says. */
    private const ADMIN_ONLY = ['platform.settings.manage', 'platform.staff.manage'];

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
