<?php

namespace App\Access;

use Illuminate\Support\Str;

/**
 * The one list of dashboard permissions, and of which permission each dashboard route needs.
 * The sidebar, the pages, the role screen and AdminMiddleware all read from here.
 *
 * Adding a dashboard page: give its route a name and put that name under the right action below.
 * A dashboard route that is not listed is refused (see AdminMiddleware), and
 * RouteCoverageTest names it.
 *
 * Shape: module => [label, menu group, actions => [action => [label, [route names]]]].
 * A route listed under several actions opens with any one of them.
 */
class PermissionCatalog
{
    /** Server tools: never available to a store account while the platform is on. */
    public const SYSTEM_MODULE = 'system';

    /**
     * Store permissions only the owner has, never a role. Whoever sets the mail server can read
     * the owner's "forgot password" mail and take over the account.
     */
    public const OWNER_ONLY = ['settings.email'];

    /**
     * The subscription page: for the store owner only, and also while the store is locked. Not a
     * permission, so nobody can remove it from a store or give it to a role. Platform only.
     */
    public const STORE_OWNER = ['admin.subscription.show', 'admin.subscription.pay'];

    /** Pages only the store owner sees, whatever the plan includes. Closed with the rest of a locked store. Platform only. */
    public const OWNER_PAGES = ['admin.activity_log'];

    /** Open to every active staff account: their own password. */
    public const ANY_STAFF = ['change_password', 'new_password'];

    private static ?array $modules = null;

    private static ?array $routes = null;

    /** @return array<string, array{label: string, group: string, actions: array<string, array{0: string, 1: list<string>}>}> */
    public static function modules(): array
    {
        return self::$modules ??= self::define();
    }

    /** @return list<string> every permission name, e.g. "orders.view" */
    public static function names(): array
    {
        $names = [];
        foreach (self::modules() as $module => $definition) {
            foreach (array_keys($definition['actions']) as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }

    /** @return list<string> permissions a store can have (everything except server tools) */
    public static function storeNames(): array
    {
        return array_values(array_filter(self::names(), fn (string $name) => ! self::isSystem($name)));
    }

    /** @return list<string> store permissions that match "orders.view" or "orders.*" */
    public static function storeMatching(string $pattern): array
    {
        return array_values(array_filter(self::storeNames(), fn (string $name) => Str::is($pattern, $name)));
    }

    public static function has(string $permission): bool
    {
        return in_array($permission, self::names(), true);
    }

    public static function isSystem(string $permission): bool
    {
        return str_starts_with($permission, self::SYSTEM_MODULE.'.');
    }

    /** Whether a role or a person may be given this permission. */
    public static function isGrantable(string $permission): bool
    {
        return self::has($permission) && ! self::isSystem($permission) && ! in_array($permission, self::OWNER_ONLY, true);
    }

    /** Only shows something; what the owner of an expired "view only" store keeps. Saving is refused by method. */
    public static function isViewing(string $permission): bool
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        return str_starts_with($action, 'view') || in_array($module, ['dashboard', 'reports'], true) || $permission === 'inventory.reports';
    }

    public static function label(string $permission): string
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        return self::modules()[$module]['actions'][$action][0] ?? $permission;
    }

    /** @return array<string, list<string>> route name => permissions, any one of which opens it */
    public static function routes(): array
    {
        if (self::$routes !== null) {
            return self::$routes;
        }

        $routes = [];
        foreach (self::modules() as $module => $definition) {
            foreach ($definition['actions'] as $action => [, $names]) {
                foreach ($names as $name) {
                    $routes[$name][] = "{$module}.{$action}";
                }
            }
        }

        return self::$routes = $routes;
    }

    /** Permissions for a route name, or null when nobody assigned one (the route is then refused). */
    public static function forRoute(?string $name): ?array
    {
        return $name === null ? null : (self::routes()[$name] ?? null);
    }

    private static function define(): array
    {
        $sales = 'Sales & Operations';
        $stock = 'Products & Stock';
        $people = 'Customers';
        $finance = 'Finance';
        $marketing = 'Marketing & Content';
        $team = 'Team & Access';
        $settings = 'Settings';
        $tools = 'Tools';

        // Pages the order form and the order edit page call while a cart is being filled.
        $orderCart = [
            'admin.order.cart_add', 'admin.order.cart_clear', 'admin.order.cart_content', 'admin.order.cart_decrement',
            'admin.order.cart_details', 'admin.order.cart_increment', 'admin.order.product_discount', 'admin.order.cart_remove',
            'admin.order.cart_shipping', 'admin.order.cart_thana_shipping', 'admin.order.cart.update',
            'admin.order.pos.apply_coupon', 'admin.order.pos.remove_coupon', 'customers.search',
        ];

        return [
            'dashboard' => self::module('Dashboard', 'Dashboard', [
                'view' => ['Open the dashboard', ['admin.dashboard']],
                'card_orders' => ['See order and customer counts', []],
                'card_traffic' => ['See traffic sources', []],
                'card_low_stock' => ['See the low stock count', []],
                'card_sms_balance' => ['See the SMS balance', ['smsgeteway.balance']],
                'card_courier' => ['See the courier plan and courier summary', ['bdcourier.myplan', 'steadfast.dashboard.widget']],
            ]),

            // ---------------------------------------------------------------- Sales
            'orders' => self::module('Orders', $sales, [
                'view' => ['View orders', [
                    'admin.orders', 'admin.orders.index', 'admin.orders.ajax', 'admin.order.quick_view', 'admin.order.invoice',
                    'admin.orders.invoice', 'admin.manual_orders.index', 'admin.manual_orders.show', 'admin.incomplete-orders.index',
                    'admin.orders.poll_new', 'admin.dashboard.new_orders_popup', 'admin.dashboard.dismiss_new_orders_popup',
                ]],
                'create' => ['Add orders', [
                    'admin.order.create', 'admin.order.store', 'admin.manual_orders.create', 'admin.manual_orders.store',
                    'admin.incomplete-orders.accept', ...$orderCart,
                ]],
                'edit' => ['Edit orders, notes and assigned staff', [
                    'admin.order.edit', 'admin.order.update', 'admin.order.update_note', 'admin.order.assign',
                    'admin.manual_orders.edit', 'admin.manual_orders.update', ...$orderCart,
                ]],
                'delete' => ['Delete orders', ['admin.order.destroy', 'admin.order.bulk_destroy', 'admin.incomplete-orders.destroy']],
                'change_status' => ['Process orders and change their status', [
                    'admin.order.process', 'admin.order_change', 'admin.order.status', 'admin.order.updateSingleStatus',
                    'admin.orders.inline-status', 'admin.manual_orders.cancel',
                ]],
                'edit_payment' => ['Change payment status', ['admin.order.updatePaymentStatus']],
                'edit_delivery' => ['Change the delivery area of an order', ['admin.order.update_shipping_location']],
                'edit_purpose' => ['Mark an order as sale, giveaway or replacement', ['admin.orders.purpose.update']],
                'send_courier' => ['Send to courier and refresh parcels', [
                    'admin.bulk_courier', 'admin.order.pathao', 'pathaocity', 'pathaozone', 'admin.redx.areas', 'admin.redx.pickup-stores',
                    'admin.courier_parcels.link', 'admin.courier_parcels.preview', 'admin.courier_parcels.refresh',
                    'admin.courier_send.preview', 'admin.order.parcel_weight', 'admin.steadfast.pickup_done',
                ]],
                'print_invoice' => ['Print and download invoices', [
                    'admin.order.order_print', 'admin.orders.print', 'admin.orders.download',
                    'admin.manual_orders.print', 'admin.manual_orders.download',
                ]],
                'duplicate_check' => ['Check for duplicate orders', [
                    'admin.duplicate.order.check', 'manualDuplicateOrder.page', 'manualDuplicateOrder.check',
                ]],
            ]),
            'refunds' => self::module('Refunds', $sales, [
                'view' => ['View refunds', ['admin.refunds.index', 'admin.refunds.show']],
                'approve' => ['Approve or reject refunds', ['admin.refunds.approve', 'admin.refunds.reject']],
                'process' => ['Pay out refunds', ['admin.refunds.process']],
                'delete' => ['Delete refunds', ['admin.refunds.destroy']],
            ]),

            // ---------------------------------------------------------------- Products & stock
            'products' => self::module('Products', $stock, [
                'view' => ['View products', [
                    'products.index', 'products.show', 'products.pending', 'inhouse.products.index', 'inhouse.products.show',
                    'admin.products.wholesale',
                ]],
                'create' => ['Add products', ['products.create', 'products.store', 'products.short_names.suggest']],
                'edit' => ['Edit products', [
                    'products.edit', 'products.update', 'products.active', 'products.inactive', 'products.approve', 'products.reject',
                    'products.image.destroy', 'products.update_deals', 'products.update_status',
                    'products.short_names', 'products.short_names.store', 'products.short_names.suggest',
                ]],
                'edit_price' => ['Change prices of existing products', []],
                'delete' => ['Delete products', ['products.destroy']],
                'import' => ['Import products from a file', [
                    'products.import', 'products.import.upload', 'products.import.template', 'products.import.show',
                    'products.import.images', 'products.import.result', 'products.import.run',
                ]],
            ]),
            'categories' => self::module('Categories', $stock, self::crud('categories', ['categories', 'subcategories', 'childcategories'])),
            'attributes' => self::module('Brands, weights, colors and sizes', $stock,
                self::crud('brands and attributes', ['brands', 'weights', 'lifestages', 'flavors', 'colors', 'sizes'])),
            'bundles' => self::module('Kitten Packs', $stock, [
                'view' => ['View packs', ['admin.kitten-pack.index']],
                'create' => ['Add packs', ['admin.kitten-pack.create', 'admin.kitten-pack.store']],
                'edit' => ['Edit packs and add-ons', ['admin.kitten-pack.edit', 'admin.kitten-pack.update', 'admin.kitten-pack.addons.store']],
                'delete' => ['Delete packs', ['admin.kitten-pack.delete']],
            ]),
            'inventory' => self::module('Inventory', $stock, [
                'view' => ['View stock', [
                    'admin.inventory.dashboard', 'admin.inventory.stock', 'admin.inventory.movements', 'admin.inventory.low_stock',
                ]],
                'adjust' => ['Adjust stock and low-stock limits', [
                    'admin.inventory.adjust', 'admin.inventory.adjust.store', 'admin.inventory.threshold',
                ]],
                'reports' => ['View stock reports', ['admin.inventory.reports']],
            ]),
            'purchases' => self::module('Purchases', $stock, [
                'view' => ['View purchases', ['purchases.index', 'purchases.invoice', 'purchases.logs']],
                'create' => ['Add purchases and pay dues', ['purchases.store', 'purchases.pay_due']],
                'edit' => ['Edit and return purchases', [
                    'purchases.edit', 'purchases.update', 'purchases.item_return', 'purchases.reverse_historical',
                ]],
                'delete' => ['Delete purchases', ['purchases.destroy']],
                'export' => ['Export purchases', ['purchases.export']],
            ]),
            'suppliers' => self::module('Suppliers', $stock, [
                'view' => ['View suppliers', ['admin.suppliers.index']],
                'create' => ['Add suppliers', ['admin.suppliers.store']],
                'edit' => ['Edit suppliers', ['admin.suppliers.edit', 'admin.suppliers.update']],
                'delete' => ['Delete suppliers', ['admin.suppliers.destroy']],
            ]),

            // ---------------------------------------------------------------- Customers
            'customers' => self::module('Customers', $people, [
                'view' => ['View customers', ['customers.index', 'customers.manage', 'customers.profile', 'customers.search']],
                'view_phone' => ['See full phone numbers', []],
                'create' => ['Add customers', ['customers.create', 'customers.store']],
                'edit' => ['Edit customers', ['customers.edit', 'customers.update', 'customers.active', 'customers.inactive']],
                'delete' => ['Delete customers', ['customers.destroy', 'customers.destroy-all']],
                'login_as' => ['Log in as a customer', ['customers.adminlog']],
            ]),
            'reviews' => self::module('Reviews', $people, [
                'view' => ['View reviews', ['reviews.index', 'reviews.pending']],
                'create' => ['Add reviews', ['reviews.create', 'reviews.store']],
                'edit' => ['Edit reviews', ['reviews.edit', 'reviews.update']],
                'approve' => ['Approve or hide reviews', ['reviews.active', 'reviews.inactive']],
                'delete' => ['Delete reviews', ['reviews.destroy']],
            ]),
            'complaints' => self::module('Complaints', $people, [
                'view' => ['View complaints and attachments', ['backEnd.complaints.index', 'backEnd.complaints.attachment']],
                'edit' => ['Change complaint status', ['backEnd.complaints.status']],
                'delete' => ['Delete complaints', ['backEnd.complaints.destroy']],
            ]),
            'messages' => self::module('Contact Messages', $people, [
                'view' => ['View messages', ['admin.contact.messages']],
                'edit' => ['Change message status', ['admin.contact.messages.status']],
                'delete' => ['Delete messages', ['admin.contact.messages.delete']],
            ]),
            'newsletter' => self::module('Newsletter Subscribers', $people, [
                'view' => ['View subscribers', ['admin.newsletter.subscribers']],
                'delete' => ['Delete subscribers', ['admin.newsletter.subscribers.delete']],
            ]),
            'fraud' => self::module('Fraud Check', 'Fraud & Risk', [
                'check' => ['Run fraud checks', ['manualFraud.page', 'manualFraud.check', 'admin.fraud.check']],
            ]),

            // ---------------------------------------------------------------- Finance
            'funds' => self::module('Fund / Account', $finance, [
                'view' => ['View the fund', ['admin.fund.index', 'admin.fund.logs']],
                'create' => ['Add and withdraw money', ['admin.fund.add', 'admin.fund.withdraw']],
                'edit' => ['Edit entries and record verified balances', [
                    'admin.fund.edit', 'admin.fund.update', 'admin.fund.liquid-balances.store',
                ]],
                'delete' => ['Delete entries', ['admin.fund.destroy']],
                'export' => ['Export the fund', ['admin.fund.export', 'admin.fund.export.pdf']],
            ]),
            'expenses' => self::module('Expenses', $finance, [
                'view' => ['View expenses', ['admin.expenses.index', 'admin.expenses.logs']],
                'create' => ['Add expenses', ['admin.expenses.store']],
                'edit' => ['Edit and reconcile expenses', ['admin.expenses.edit', 'admin.expenses.update', 'admin.expenses.reconcile']],
                'delete' => ['Delete expenses', ['admin.expenses.destroy']],
                'export' => ['Export expenses', ['admin.expenses.export']],
            ]),
            'reports' => self::module('Reports', $finance, [
                'view_revenue' => ['See revenue and profit on the dashboard', []],
                'orders' => ['Order report', ['admin.reports.orders', 'admin.order_report']],
                'purchases' => ['Purchase report', ['admin.reports.purchases']],
                'expenses' => ['Expense report', ['admin.reports.expenses']],
                'stock' => ['Stock report', ['admin.reports.stock', 'admin.stock_report']],
                'profit_loss' => ['Profit and loss', ['admin.reports.profit_loss']],
                'search_misses' => ['Search misses', ['admin.reports.search_misses', 'admin.reports.search_misses.destroy']],
            ]),

            // ---------------------------------------------------------------- Marketing & content
            'blog' => self::module('Blog', $marketing, [
                'view' => ['View posts', ['admin.blog.index']],
                'create' => ['Add posts', ['admin.blog.create', 'admin.blog.store', 'admin.blog.slug_preview']],
                'edit' => ['Edit posts', ['admin.blog.edit', 'admin.blog.update', 'admin.blog.slug_preview']],
                'delete' => ['Delete posts', ['admin.blog.delete']],
                'comments' => ['Moderate comments', [
                    'admin.blog_comments.index', 'admin.blog_comments.status', 'admin.blog_comments.reply', 'admin.blog_comments.destroy',
                ]],
            ]),
            'testimonials' => self::module('Testimonials', $marketing, [
                'view' => ['View testimonials', ['admin.testimonial.index']],
                'create' => ['Add testimonials', ['admin.testimonial.create', 'admin.testimonial.store']],
                'edit' => ['Edit testimonials', ['admin.testimonial.edit', 'admin.testimonial.update']],
                'delete' => ['Delete testimonials', ['admin.testimonial.delete']],
            ]),
            'banners' => self::module('Banner & Sliders', $marketing, self::crud('banners', ['banners', 'banner_category'])),
            'popups' => self::module('Popup Offer', $marketing, [
                'view' => ['View popups', ['admin.popup.index']],
                'create' => ['Add popups', ['admin.popup.store']],
                'edit' => ['Edit popups', ['admin.popup.edit', 'admin.popup.update', 'admin.popup.status']],
                'delete' => ['Delete popups', ['admin.popup.destroy']],
            ]),
            'landing_pages' => self::module('Landing Pages', $marketing,
                self::crud('landing pages', ['campaign'], edit: ['campaign.image.destroy'])),
            'social_posting' => self::module('Facebook Page Post', $marketing, [
                'post' => ['Post products to the page', ['admin.facebook_page.post_product']],
                'manage' => ['Change the page connection', ['admin.facebook_page.settings', 'admin.facebook_page.save_settings']],
            ]),
            'ads' => self::module('Live Ads Result', $marketing, [
                'view' => ['View ad results', [
                    'admin.ads_analytics.dashboard', 'admin.ads_analytics.facebook', 'admin.ads_analytics.google',
                    'admin.ads_analytics.tiktok', 'admin.ads_analytics.live_data',
                ]],
                'manage' => ['Change ad account connections', ['admin.ads_analytics.settings', 'admin.ads_analytics.save_settings']],
            ]),
            'sms' => self::module('Send Custom SMS', $marketing, [
                'send' => ['Send SMS', ['admin.sms.custom.page', 'admin.sms.custom.send']],
            ]),
            'coupons' => self::module('Coupons', $marketing, [
                'view' => ['View coupons', ['admin.coupons.index']],
                'create' => ['Add coupons', ['admin.coupons.create', 'admin.coupons.store']],
                'edit' => ['Edit coupons', ['admin.coupons.edit', 'admin.coupons.update']],
                'delete' => ['Delete coupons', ['admin.coupons.destroy']],
            ]),
            'pages' => self::module('Website Pages', $marketing, self::crud('pages', ['pages'])),

            // ---------------------------------------------------------------- Team
            'staff' => self::module('Staff', $team, [
                'view' => ['View staff', ['users.index']],
                'create' => ['Add staff', ['users.create', 'users.store']],
                'edit' => ['Edit staff and their roles', ['users.edit', 'users.update', 'users.link']],
                'deactivate' => ['Activate or deactivate staff', ['users.active', 'users.inactive']],
            ]),
            'roles' => self::module('Roles', $team, [
                'view' => ['View roles', ['roles.index', 'roles.show']],
                'create' => ['Add roles', ['roles.create', 'roles.store']],
                'edit' => ['Edit roles', ['roles.edit', 'roles.update']],
                'delete' => ['Delete roles', ['roles.destroy']],
            ]),
            'hr_employees' => self::module('Employees', $team, [
                'view' => ['View employees', ['admin.employees.index', 'admin.employees.show']],
                'edit' => ['Add, edit and delete employees', [
                    'admin.employees.create', 'admin.employees.store', 'admin.employees.import', 'admin.employees.edit',
                    'admin.employees.update', 'admin.employees.destroy',
                ]],
            ]),
            'hr_attendance' => self::module('Attendance', $team, [
                'view' => ['View attendance', ['admin.attendances.index']],
                'edit' => ['Record attendance', [
                    'admin.attendances.create', 'admin.attendances.store', 'admin.attendances.bulk', 'admin.attendances.edit',
                    'admin.attendances.update', 'admin.attendances.destroy',
                ]],
            ]),
            'hr_leaves' => self::module('Leaves', $team, [
                'view' => ['View leaves', ['admin.leaves.index']],
                'edit' => ['Add and approve leaves', [
                    'admin.leaves.create', 'admin.leaves.store', 'admin.leaves.edit', 'admin.leaves.update',
                    'admin.leaves.destroy', 'admin.leaves.approve', 'admin.leaves.reject',
                ]],
            ]),
            'hr_salaries' => self::module('Salaries', $team, [
                'view' => ['View salaries', ['admin.salaries.index', 'admin.salaries.show']],
                'edit' => ['Calculate salaries', ['admin.salaries.calculate', 'admin.salaries.bulk_calculate']],
            ]),
            'hr_bonuses' => self::module('Bonuses', $team, [
                'view' => ['View bonuses', ['admin.bonuses.index']],
                'edit' => ['Add, approve and pay bonuses', [
                    'admin.bonuses.create', 'admin.bonuses.store', 'admin.bonuses.edit', 'admin.bonuses.update',
                    'admin.bonuses.destroy', 'admin.bonuses.approve', 'admin.bonuses.reject', 'admin.bonuses.pay',
                ]],
            ]),
            'hr_salary_payments' => self::module('Salary Payments', $team, [
                'view' => ['View salary payments', ['admin.salary_payments.index', 'admin.salary_payments.show']],
                'edit' => ['Pay salaries', [
                    'admin.salary_payments.create', 'admin.salary_payments.store', 'admin.salary_payments.pay_from_salary',
                ]],
            ]),
            'riders' => self::module('Delivery Persons', $tools, [
                'view' => ['View riders and wallets', ['admin.delivery-boys.index', 'admin.delivery-boys.wallet']],
                'create' => ['Add riders', ['admin.delivery-boys.create', 'admin.delivery-boys.store']],
                'edit' => ['Edit riders', ['admin.delivery-boys.edit', 'admin.delivery-boys.update']],
                'pay' => ['Pay rider salaries', ['admin.delivery-boys.salary']],
                'withdrawals' => ['Approve rider withdrawals', [
                    'admin.delivery-boys.withdrawals', 'admin.delivery-boys.withdrawals.approve', 'admin.delivery-boys.withdrawals.reject',
                ]],
            ]),

            // ---------------------------------------------------------------- Settings
            'settings' => self::module('Settings', $settings, [
                'general' => ['General settings', self::resource('settings')],
                'social' => ['Social media links', self::resource('socialmedias')],
                'contact' => ['Contact details', array_values(array_diff(self::resource('contact'), ['contact.create', 'contact.store']))],
                'seo' => ['SEO settings', ['admin.seo_settings.index', 'admin.seo_settings.update']],
                'sitemap' => ['Sitemap settings', ['admin.sitemap.index', 'admin.sitemap.generate']],
                'email' => ['Email settings', ['email_setting', 'email_setting.update']],
                'tracking' => ['Tracking and pixels', [
                    ...self::resource('tagmanagers'), ...self::resource('pixels'), ...self::resource('tiktok.pixels'),
                ]],
                'payment_gateways' => ['Payment gateways', [
                    'paymentgeteway.manage', 'paymentgeteway.update', 'manual-payment-gateway.manage', 'manual-payment-gateway.store',
                    'manual-payment-gateway.update', 'manual-payment-gateway.destroy',
                ]],
                'sms_gateway' => ['SMS gateway', ['smsgeteway.manage', 'smsgeteway.update', 'smsgeteway.toggle', 'smsgeteway.balance']],
                'courier' => ['Courier accounts', [
                    'courierapi.manage', 'courierapi.update', 'admin.courierapi.pathao.generate_token',
                    'admin.steadfast.settings', 'admin.steadfast.settings.update',
                ]],
                'facebook_capi' => ['Facebook CAPI', ['admin.facebook_capi.edit', 'admin.facebook_capi.update']],
                'fraud_api' => ['Fraud API settings', ['admin.fraud.index', 'admin.fraud.update', 'manualFraud.settings', 'bdcourier.myplan']],
                'order_restriction' => ['Order restriction', ['admin.order.restriction.setting.index', 'admin.order.restriction.setting.update']],
                'order_status' => ['Order statuses', self::resource('orderstatus')],
                'ip_block' => ['IP block', [
                    'customers.ip_block', 'customers.ipblock.store', 'customers.ipblock.quick', 'customers.ipblock.update', 'customers.ipblock.destroy',
                ]],
                'delivery_locations' => ['Delivery areas and charges', [
                    ...self::resource('shippingcharges'),
                    ...array_diff(self::resource('admin.delivery.divisions'), ['admin.delivery.divisions.active', 'admin.delivery.divisions.inactive']),
                    ...array_diff(self::resource('admin.delivery.districts'), ['admin.delivery.districts.active', 'admin.delivery.districts.inactive']),
                    ...array_diff(self::resource('admin.delivery.thanas'), ['admin.delivery.thanas.active', 'admin.delivery.thanas.inactive']),
                ]],
                'clear_cache' => ["Clear this store's cache", ['admin.clear.cache']],
            ]),

            // ---------------------------------------------------------------- Server tools
            self::SYSTEM_MODULE => self::module('Server tools', 'System', [
                'cron' => ['Cron jobs', [
                    'admin.cron.index', 'admin.cron.run_now', 'admin.cron.settings', 'admin.cron.status', 'admin.cron.toggle',
                ]],
                'error_log' => ['Error log', ['error-log.index', 'error-log.create', 'error-log.test']],
                'backups' => ['Database backups', [
                    'admin.backups.index', 'admin.backups.database', 'admin.backups.google-drive', 'admin.backups.google.callback',
                    'admin.backups.google.connect', 'admin.backups.google.disconnect', 'admin.backups.google.test',
                ]],
                'clear_cache' => ['Clear the whole server cache', ['admin.server_cache.clear']],
            ]),
        ];
    }

    private static function module(string $label, string $group, array $actions): array
    {
        return ['label' => $label, 'group' => $group, 'actions' => $actions];
    }

    /** view/create/edit/delete for menus built from the theme's standard screens. */
    private static function crud(string $noun, array $prefixes, array $edit = []): array
    {
        $routes = fn (string ...$actions) => array_merge(...array_map(
            fn (string $prefix) => array_map(fn (string $action) => "{$prefix}.{$action}", $actions), $prefixes
        ));

        return [
            'view' => ["View {$noun}", $routes('index')],
            'create' => ["Add {$noun}", $routes('create', 'store')],
            'edit' => ["Edit {$noun}", [...$routes('edit', 'update', 'active', 'inactive'), ...$edit]],
            'delete' => ["Delete {$noun}", $routes('destroy')],
        ];
    }

    /** Every route of one standard screen, for settings pages that need a single permission. */
    private static function resource(string $prefix): array
    {
        return array_map(fn (string $action) => "{$prefix}.{$action}",
            ['index', 'create', 'store', 'edit', 'update', 'active', 'inactive', 'destroy']);
    }
}
