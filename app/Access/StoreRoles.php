<?php

namespace App\Access;

use Illuminate\Database\Connection;
use Illuminate\Support\Str;

/**
 * The staff roles in one store's database: converts the old permission names once and adds
 * the ready-made roles. Only rows are added; the old rows stay, so the previous version of
 * the code keeps working if this release is rolled back.
 */
class StoreRoles
{
    /** Ready-made roles a store admin can edit. "orders.*" means every action of that menu. */
    public const READY_MADE = [
        'Manager' => ['dashboard.*', 'orders.*', 'refunds.*', 'products.*', 'categories.*', 'attributes.*', 'bundles.*', 'inventory.*',
            'purchases.*', 'suppliers.*', 'customers.view', 'customers.view_phone', 'customers.create', 'customers.edit', 'reviews.*',
            'complaints.*', 'messages.*', 'newsletter.*', 'fraud.*', 'expenses.view', 'expenses.create', 'reports.*', 'blog.*',
            'testimonials.*', 'banners.*', 'popups.*', 'landing_pages.*', 'coupons.*', 'pages.*', 'sms.*', 'staff.view', 'roles.view',
            'riders.*', 'settings.order_status', 'settings.delivery_locations', 'settings.clear_cache'],
        'Order Processor' => ['dashboard.view', 'dashboard.card_orders', 'dashboard.card_courier', 'orders.view', 'orders.create', 'orders.edit',
            'orders.change_status', 'orders.edit_payment', 'orders.edit_delivery', 'orders.send_courier', 'orders.print_invoice',
            'orders.duplicate_check', 'refunds.view', 'customers.view', 'customers.view_phone', 'fraud.check', 'products.view'],
        'Inventory Staff' => ['dashboard.view', 'dashboard.card_low_stock', 'products.view', 'products.create', 'products.edit', 'products.import',
            'categories.view', 'attributes.view', 'bundles.view', 'inventory.*', 'purchases.view', 'purchases.create', 'suppliers.view',
            'suppliers.create', 'suppliers.edit', 'reports.stock', 'reports.purchases'],
        'Marketing' => ['dashboard.view', 'dashboard.card_traffic', 'products.view', 'reviews.*', 'blog.*', 'testimonials.*', 'banners.*', 'popups.*',
            'landing_pages.*', 'social_posting.post', 'ads.view', 'coupons.*', 'pages.*', 'newsletter.view', 'sms.send', 'settings.seo',
            'settings.social', 'settings.tracking', 'reports.search_misses'],
        'Accountant' => ['dashboard.view', 'dashboard.card_orders', 'orders.view', 'orders.print_invoice', 'refunds.view', 'refunds.process',
            'purchases.view', 'purchases.export', 'suppliers.view', 'funds.*', 'expenses.*', 'reports.*', 'hr_salaries.*', 'hr_bonuses.view',
            'hr_salary_payments.*'],
    ];

    /**
     * Old name => new names. Where the old code let only an admin do something (edit or delete
     * expenses, funds and purchases; backups; the error log) nothing is granted. The mail
     * server settings (email-setting-list) stay with the owner: see PermissionCatalog::OWNER_ONLY.
     */
    public const OLD_NAMES = [
        'dashboard-view' => ['dashboard.view', 'dashboard.card_orders', 'dashboard.card_traffic', 'dashboard.card_low_stock',
            'dashboard.card_sms_balance', 'dashboard.card_courier'],
        'order-list' => ['orders.view', 'orders.print_invoice', 'orders.duplicate_check', 'refunds.view', 'customers.view_phone'],
        'order-create' => ['orders.create'],
        'order-edit' => ['orders.edit', 'orders.change_status', 'orders.edit_payment', 'orders.send_courier', 'settings.order_status'],
        'order-manage' => ['refunds.approve', 'refunds.process', 'settings.ip_block'],
        'shipping-edit' => ['orders.edit_delivery', 'settings.delivery_locations'],
        'delivery-location-list' => ['settings.delivery_locations'],
        'product-list' => ['products.view', 'bundles.view', 'inventory.view', 'inventory.reports'],
        'product-create' => ['products.create', 'products.import', 'bundles.create'],
        'product-edit' => ['products.edit', 'products.edit_price', 'bundles.edit', 'inventory.adjust'],
        'product-delete' => ['products.delete', 'bundles.delete'],
        'category-list' => ['categories.view'], 'category-create' => ['categories.create'],
        'category-edit' => ['categories.edit'], 'category-delete' => ['categories.delete'],
        'subcategory-list' => ['categories.view'], 'subcategory-create' => ['categories.create'],
        'subcategory-edit' => ['categories.edit'], 'subcategory-delete' => ['categories.delete'],
        'childcategory-list' => ['categories.view'], 'childcategory-create' => ['categories.create'],
        'childcategory-edit' => ['categories.edit'], 'childcategory-delete' => ['categories.delete'],
        'attribute-list' => ['attributes.view'], 'attribute-create' => ['attributes.create'],
        'attribute-edit' => ['attributes.edit'], 'attribute-delete' => ['attributes.delete'],
        'brand-list' => ['attributes.view'], 'brand-create' => ['attributes.create'], 'brand-edit' => ['attributes.edit'],
        'color-list' => ['attributes.view'], 'color-create' => ['attributes.create'],
        'color-edit' => ['attributes.edit'], 'color-delete' => ['attributes.delete'],
        'size-list' => ['attributes.view'], 'size-create' => ['attributes.create'], 'size-edit' => ['attributes.edit'],
        'purchase-list' => ['purchases.view', 'purchases.export'], 'purchase-create' => ['purchases.create'],
        'supplier-list' => ['suppliers.view'], 'supplier-create' => ['suppliers.create'], 'supplier-edit' => ['suppliers.edit'],
        'customer-list' => ['customers.view', 'customers.view_phone'], 'customer-create' => ['customers.create'], 'customer-edit' => ['customers.edit'],
        'review-list' => ['reviews.view', 'reviews.approve'], 'review-create' => ['reviews.create', 'reviews.edit'],
        'complaint-list' => ['complaints.view'], 'complaint-edit' => ['complaints.edit'],
        'contact-list' => ['messages.view'], 'contact-edit' => ['settings.contact', 'messages.edit'], 'contact-delete' => ['messages.delete'],
        'newsletter-list' => ['newsletter.view', 'newsletter.delete'],
        'fraud-check' => ['fraud.check'], 'fraud-setting-edit' => ['settings.fraud_api'],
        'fund-list' => ['funds.view', 'funds.export', 'orders.edit_purpose'], 'fund-create' => ['funds.create'],
        'expense-list' => ['expenses.view', 'expenses.export'], 'expense-create' => ['expenses.create'],
        'report-view' => ['reports.view_revenue', 'reports.orders', 'reports.purchases', 'reports.expenses', 'reports.stock',
            'reports.profit_loss', 'reports.search_misses'],
        'order-report' => ['reports.orders'], 'purchase-report' => ['reports.purchases'], 'expense-report' => ['reports.expenses'],
        'stock-report' => ['reports.stock'], 'profit-loss-report' => ['reports.profit_loss', 'reports.view_revenue'],
        'blog-list' => ['blog.view', 'blog.comments'], 'blog-create' => ['blog.create'], 'blog-edit' => ['blog.edit'], 'blog-delete' => ['blog.delete'],
        'banner-list' => ['banners.view', 'testimonials.view'], 'banner-create' => ['banners.create', 'testimonials.create'],
        'banner-edit' => ['banners.edit', 'testimonials.edit'], 'banner-delete' => ['banners.delete', 'testimonials.delete'],
        'banner-category-list' => ['banners.view'], 'banner-category-create' => ['banners.create'],
        'banner-category-edit' => ['banners.edit'], 'banner-category-delete' => ['banners.delete'],
        'popup-list' => ['popups.view'], 'popup-manage' => ['popups.view', 'popups.create', 'popups.edit', 'popups.delete'],
        'campaign-list' => ['landing_pages.view'], 'campaign-create' => ['landing_pages.create', 'landing_pages.edit'],
        'pixel-manage' => ['settings.tracking', 'social_posting.post', 'social_posting.manage', 'ads.view', 'ads.manage'],
        'sms-send' => ['sms.send'],
        'coupon-list' => ['coupons.view'], 'coupon-create' => ['coupons.create'], 'coupon-edit' => ['coupons.edit'], 'coupon-delete' => ['coupons.delete'],
        'page-list' => ['pages.view'], 'page-create' => ['pages.create'], 'page-edit' => ['pages.edit'], 'page-delete' => ['pages.delete'],
        'role-list' => ['roles.view'], 'role-create' => ['roles.create'], 'role-edit' => ['roles.edit'], 'role-delete' => ['roles.delete'],
        'employee-list' => ['hr_employees.view', 'hr_employees.edit'], 'attendance-list' => ['hr_attendance.view', 'hr_attendance.edit'],
        'leave-list' => ['hr_leaves.view', 'hr_leaves.edit'], 'salary-list' => ['hr_salaries.view', 'hr_salaries.edit'],
        'bonus-list' => ['hr_bonuses.view', 'hr_bonuses.edit'], 'salary-payment-list' => ['hr_salary_payments.view', 'hr_salary_payments.edit'],
        'delivery-boy-list' => ['riders.view', 'riders.create', 'riders.edit', 'riders.pay'], 'delivery-withdrawal-list' => ['riders.withdrawals'],
        'setting-edit' => ['settings.general', 'settings.order_restriction'], 'social-edit' => ['settings.social'],
        'seo-manage' => ['settings.seo'], 'sitemap-manage' => ['settings.sitemap'],
        'api-manage' => ['settings.payment_gateways', 'settings.sms_gateway', 'settings.courier', 'settings.facebook_capi'],
        'cache-clear' => ['settings.clear_cache'],
    ];

    /** Safe to run again: existing roles keep the edits made since. */
    public static function install(Connection $db): void
    {
        $db->transaction(function () use ($db) {
            $firstRun = $db->table('permissions')->where('guard_name', 'admin')->whereIn('name', PermissionCatalog::names())->doesntExist();
            $ids = self::permissionIds($db);
            if ($firstRun) {
                self::convert($db, 'role_has_permissions', ['role_id'], $ids);
                self::convert($db, 'model_has_permissions', ['model_type', 'model_id'], $ids);
            }

            foreach (array_keys(self::READY_MADE) as $name) {
                if ($db->table('roles')->where(['name' => $name, 'guard_name' => 'admin'])->exists()) {
                    continue;
                }
                $roleId = $db->table('roles')->insertGetId(['name' => $name, 'guard_name' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
                $db->table('role_has_permissions')->insert(array_map(
                    fn (string $permission) => ['permission_id' => $ids[$permission], 'role_id' => $roleId], self::readyMade($name)
                ));
            }
        });
        self::forgetCache();
    }

    /** Removes what install() added. A ready-made role that somebody has been given stays, without permissions. */
    public static function uninstall(Connection $db): void
    {
        $db->transaction(function () use ($db) {
            $permissions = $db->table('permissions')->where('guard_name', 'admin')->whereIn('name', PermissionCatalog::names())->pluck('id');
            $roles = $db->table('roles')->where('guard_name', 'admin')->whereIn('name', array_keys(self::READY_MADE))
                ->whereNotIn('id', $db->table('model_has_roles')->select('role_id'))->pluck('id');

            $db->table('role_has_permissions')->whereIn('permission_id', $permissions)->orWhereIn('role_id', $roles)->delete();
            $db->table('model_has_permissions')->whereIn('permission_id', $permissions)->delete();
            $db->table('permissions')->whereIn('id', $permissions)->delete();
            $db->table('roles')->whereIn('id', $roles)->delete();
        });
        self::forgetCache();
    }

    /** @return list<string> */
    public static function readyMade(string $role): array
    {
        return array_values(array_filter(PermissionCatalog::storeNames(), fn (string $name) => PermissionCatalog::isGrantable($name) && Str::is(self::READY_MADE[$role], $name)));
    }

    /** @return array<string, int> every catalog name => row id, adding the missing rows */
    private static function permissionIds(Connection $db): array
    {
        $db->table('permissions')->insertOrIgnore(array_map(
            fn (string $name) => ['name' => $name, 'guard_name' => 'admin', 'created_at' => now(), 'updated_at' => now()], PermissionCatalog::storeNames()
        ));

        return $db->table('permissions')->where('guard_name', 'admin')->whereIn('name', PermissionCatalog::names())->pluck('id', 'name')->all();
    }

    private static function convert(Connection $db, string $table, array $owner, array $ids): void
    {
        $new = [];
        foreach ($db->table($table)->join('permissions', 'permissions.id', '=', "{$table}.permission_id")
            ->where('permissions.guard_name', 'admin')->whereIn('permissions.name', array_keys(self::OLD_NAMES))
            ->get([...array_map(fn ($column) => "{$table}.{$column}", $owner), 'permissions.name']) as $row) {
            foreach (self::OLD_NAMES[$row->name] as $name) {
                $holder = array_intersect_key((array) $row, array_flip($owner));
                $new[implode('|', $holder).'|'.$name] = $holder + ['permission_id' => $ids[$name]];
            }
        }
        foreach (array_chunk(array_values($new), 200) as $rows) {
            $db->table($table)->insertOrIgnore($rows);
        }
    }

    private static function forgetCache(): void
    {
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
