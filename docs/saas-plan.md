# SaaS plan

Source: `docs/saas-roles-subscription-prompt.md`. Phase 0 inspected on 2026-12-25 against branch `role` (same commit as `master`, a0030bf) and the local copy of the Eco Earth BD database (`sass_eco`). Plan approved with the owner's answers on 2026-12-26 (§10).

## Status

| Phase | State | Branch | Detailed plan |
|---|---|---|---|
| 0 Inspect and plan | done | — | this file |
| 1 Merchant separation | done, waiting for the owner's check (§12) | `saas/phase-1` | `docs/superpowers/plans/2026-12-26-saas-phase-1-merchant-separation.md` |
| 1b Remove vendor, reseller and mobile app | done, waiting for the owner's check (§13) | `saas/phase-1b` (from `saas/phase-1`) | `docs/superpowers/plans/2026-12-27-saas-phase-1b-remove-vendor-reseller-app.md` |
| 2 Roles and permissions | done, checked by the owner (§14) | `saas/phase-2` (from `saas/phase-1b`) | `docs/superpowers/plans/2026-12-27-saas-phase-2-roles-permissions.md` |
| 3 Subscription and lock | done, checked by the owner (§15) | `saas/phase-3` (from `saas/phase-2`) | `docs/superpowers/plans/2026-12-27-saas-phase-3-subscription-lock.md` |
| 4 System admin panel | done, checked by the owner (§16) | `saas/phase-4` (from `saas/phase-3`) | `docs/superpowers/plans/2026-12-28-saas-phase-4-system-admin-panel.md` |
| 5 Merchant staff screens | done, the owner gave the go-ahead for Phase 6 (§17) | `saas/phase-5` (from `saas/phase-4`) | `docs/superpowers/plans/2026-12-29-saas-phase-5-merchant-staff-screens.md` |
| 6 Final check | done, checked by the owner (§18, [go-live guide](go-live-guide.md)) | `saas/phase-6` (from `saas/phase-5`) | `docs/superpowers/plans/2026-12-29-saas-phase-6-final-check.md` |
| After 6: all backups, "Bilai Para" | done, waiting for the owner's check (§19). **Go live with this branch** | `saas/before-second-store` (from `saas/phase-6`) | — |

The "Bilai Ghor" texts and `bilaighor.bd` links were fixed on `master` before Phase 1 (commit 926749b).

---

## 1. Stack and login

| Item | Found |
|---|---|
| Framework | Laravel 12.48, PHP 8.2+ (local 8.3), MySQL, Blade views, jQuery/Bootstrap admin theme |
| Packages that matter | spatie/laravel-permission 6 (roles/permissions), laravel/sanctum (mobile API tokens), laravel/socialite (Google/Facebook customer login), hardevine/shoppingcart (session cart), spatie/laravel-sitemap, dompdf, phpspreadsheet, intervention/image 2 |
| Login guards | `admin` (default guard, `users` table) · `web` (same table, unused) · `customer` (`customers` table) · `delivery_boy` (`delivery_boys` table) · Sanctum tokens for the mobile app (customers) |
| Admin gate | `AdminMiddleware` lets in user #1, anyone with role "admin", and **anyone with any Spatie role at all**; it only turns away "vendor" and "reseller" |
| Super-admin rule | `Gate::before` in `AuthServiceProvider` returns true for user **id 1** or any role named "admin" — hard-coded by id |
| Hidden login | `/super/7575` (SuperLoginController) and `/super/7575/clear`, which runs `optimize:clear` |
| Screen lock | `lock` middleware + `admin/locked` page — a session "lock screen", unrelated to subscriptions (name clash only) |
| Sessions / cache / queue | file sessions, file cache, `QUEUE_CONNECTION=sync` (no queued jobs; `app/Jobs` does not exist) |
| Tests | 35 feature test files. `phpunit.xml` forces database `bilaigho_web_testing`, which did not exist on this PC. It was created on 2026-12-26 as a schema-only copy of `sass_eco`, because the migrations cannot build a database from scratch (the 2023 Spatie permission migration uses a property removed in Spatie 6). Baseline: 272 tests, 57 errors, 18 failures before the Bilai Ghor fix; 57 errors and 17 failures after it. The failing tests expect sample data the schema-only copy does not have. Phase 1 counts as clean if this number does not grow |

### Roles and permissions that already exist (Eco Earth BD database)

- 146 Spatie permissions in `name-action` style (`order-list`, `product-create`, `report-view`, …), all guard `admin`. Some duplicates (`order-list`, `order-edit`, `order-create` appear twice). `user-list` is used in the sidebar but **does not exist** in the table.
- 6 roles: Admin (73 perms, 5 assignments), Super Viser (129 perms), Salesman (60 perms), vendor, reseller, customer (guard `customer`).
- Only **1** row in `users`; 19 rows in `model_has_roles` mostly point at deleted users.
- The sidebar (`resources/views/backEnd/layouts/partials/sidebar.blade.php`) already uses `@can`/`@canany` per item, inside `<x-admin.menu-group>` sections that hide when empty. Kitten Packs, Inventory and Testimonials have **no** check.
- Server side: only 23 of 96 admin controllers declare `permission:` middleware. **449 of the 578 admin-guarded routes have no permission check.** Examples with none at all: OrderController (45 routes), CustomerManageController (18), ApiIntegrationController (13, holds API keys), UserController (8), FundController, ExpenseController, ReportController, CronJobController, ErrorLogController, EmailSettingController.
- Kitten Pack (7) and Testimonial (6) admin routes use plain `auth` instead of `auth:admin, admin` — any logged-in admin-table user (including vendor/reseller roles) can use them.
- Dashboard revenue and finance cards (Total Revenue, Net Revenue, Finance Summary, Today Net Profit) have no check; only Products/Categories/Recent Orders blocks do.

## 2. One app or several, and hosting

- **One Laravel app** serves everything on one domain: storefront, admin dashboard (`/admin/...`), vendor panel (`/vendor`), reseller panel (`/reseller`, `/r/{slug}`), rider panel (`/delivery`), customer area (`/customer`), and the mobile API (`/api/v1/...`). `user.apk` in the repo root suggests a store-specific Android app.
- Vendor (marketplace sellers) and reseller features exist but are **switched off** in `config/business.php`; `DisableLegacyCommerceFeatures` returns 404 for them.
- There is already a small "custom domain" feature: `ResellerCustomDomain` maps a reseller's custom domain to their landing page. It is disabled, but it shows the domain-lookup pattern.
- The codebase is a fork of **Bilai Ghor** (cat shop). A separate copy runs as `C:\laragon\www\bilaiGhor` with its own database `mystore`.
- Production: cPanel shared hosting, LiteSpeed, ea-php82, app at `public_html/eco` with the project root as web root (`asset('public/...')`), deployed by cPanel Git Version Control. **No terminal/SSH.** PHP `fileinfo` is not loaded on the live PHP (banner uploads fail). Live domain: ecoearthbd.com.

## 3. Proposed permission list, from the real sidebar and routes

Naming `module.action`. "Now" = check that exists today. Counts are admin routes per controller.

| Module | Sidebar item(s) | Controllers (routes) | Now | Proposed permissions |
|---|---|---|---|---|
| dashboard | Dashboard | DashboardController (6) | none | `dashboard.view`; cards: `dashboard.card_sms_balance`, `dashboard.card_courier`, `dashboard.card_traffic`, `dashboard.card_orders`, `reports.view_revenue` (revenue, delivery charge, net revenue, finance summary, net profit), `dashboard.card_low_stock`. Quick actions reuse the target permission (`orders.create`, `products.create`, `orders.view`, `products.view`, `inventory.view`, `purchases.create`) |
| orders | Orders → All / Manual / Incomplete | OrderController (45), ManualOrderController (9), IncompleteOrderController (3), InlineOrderStatusController (1), OrderPaymentController (1), OrderPurposeController (1), CourierSendController (3), CourierParcelController (3) | none | `orders.view`, `orders.create`, `orders.edit`, `orders.delete`, `orders.export`, `orders.change_status`, `orders.edit_payment`, `orders.send_courier`, `orders.print_invoice`, `orders.duplicate_check` |
| refunds | Refunds | RefundController (6) | sidebar only | `orders.refund` (view/create), `refunds.approve`, `refunds.process` |
| products | Products → All / Add / Import | ProductController (16), InhouseProductController (2), ProductImportController (7), ProductShortNameController (3), WholesaleProductController (11) | partial | `products.view`, `products.create`, `products.edit`, `products.delete`, `products.import`, `products.export`, `products.edit_price` |
| categories | Categories / Sub / Child | Category (8), Subcategory (8), Childcategory (8) | yes (old names) | `categories.view/create/edit/delete` |
| attributes | Brands, Weights, Life Stages, Flavors, Colors, Sizes | Brand (8), Weight (8), LifeStage (8), Flavor (8), Color (8), Size (8) | partial | `attributes.view/create/edit/delete` (one module; brands could be split out) |
| bundles | Kitten Packs | KittenPackController (7) | none, wrong guard | `bundles.view/create/edit/delete` |
| inventory | Inventory → Dashboard / Stock / Movements / Low Stock / Adjustments / Reports | InventoryController (8) | none | `inventory.view`, `inventory.adjust`, `inventory.reports` |
| purchases | Purchases | PurchaseController (11) | sidebar only | `purchases.view/create/edit/delete` |
| suppliers | Suppliers | SupplierController (5) | sidebar only | `suppliers.view/create/edit/delete`, `suppliers.pay` |
| customers | Customers | CustomerManageController (18) | sidebar only | `customers.view`, `customers.create`, `customers.edit`, `customers.delete`, `customers.export`, `customers.view_phone` |
| reviews | Reviews → Pending / All | ReviewController (9) | sidebar only | `reviews.view`, `reviews.approve`, `reviews.delete` |
| complaints | Complaints | AdminComplaintController (4) | sidebar only | `complaints.view`, `complaints.edit`, `complaints.delete` |
| messages | Contact Messages | ContactMessageController (3) | yes | `messages.view`, `messages.delete` |
| newsletter | Newsletter Subscribers | NewsletterSubscriberController (2) | sidebar only | `newsletter.view`, `newsletter.export` |
| fraud | Fraud & Risk → Manual check | ManualFraudCheckController (3), duplicate-order check (OrderController) | partial | `fraud.check` |
| funds | Fund / Account | FundController (10) | sidebar only | `funds.view/create/edit` |
| expenses | Expenses | ExpenseController (8) | sidebar only | `expenses.view/create/edit/delete` |
| reports | Reports → Orders / Purchases / Expenses / Stock / Profit-Loss / Search misses | ReportController (5), SearchMissController (2) | sidebar only | `reports.orders`, `reports.purchases`, `reports.expenses`, `reports.stock`, `reports.profit_loss`, `reports.search_misses`, `reports.view_revenue`, `reports.export` |
| blog | Blog → Posts / Create / Comments | BlogController (7), BlogCommentController (4) | sidebar only | `blog.view/create/edit/delete`, `blog.comments` |
| testimonials | Testimonials | TestimonialController (6) | none, wrong guard | `testimonials.view/create/edit/delete` |
| banners | Banner & Sliders | BannerController (8), BannerCategoryController (8) | yes | `banners.view/create/edit/delete` |
| popups | Popup Offer | PopupController (6) | sidebar only | `popups.view/edit` |
| landing_pages | Landing Page → Campaign / Create | CampaignController (9) | sidebar only | `landing_pages.view/create/edit/delete` |
| social_posting | Facebook Page Post | FacebookPageController (3) | sidebar only | `social_posting.manage` |
| ads | Live Ads Result | AdsAnalyticsController (7) | sidebar only | `ads.view` |
| sms | Send SMS | ApiIntegrationController sms_custom_send (2) | sidebar only | `sms.send` |
| coupons | Coupons | CouponController (6) | sidebar only | `coupons.view/create/edit/delete` |
| pages | Pages | CreatePageController (8) | yes | `pages.view/create/edit/delete` |
| staff | Users → User | UserController (8) | none | becomes merchant **Staff** screen: `staff.view/invite/edit/deactivate` |
| roles | Users → Roles | RoleController (7) | yes | `roles.view/create/edit/delete` (store roles only) |
| (system) | Users → Permissions | PermissionController (6) | yes | **removed**: the permission list lives in code, nobody edits it from the app |
| hr | CRM / HR → Employees / Attendance / Leaves / Salaries / Bonuses / Salary Payments | Employee (8), Attendance (7), Leave (8), Salary (4), Bonus (9), SalaryPayment (5) | sidebar only | `hr.employees`, `hr.attendance`, `hr.leaves`, `hr.salaries`, `hr.bonuses`, `hr.salary_payments` (each with view/edit), `hr.view_salary` |
| riders | Tools → Delivery persons / Rider withdrawals | DeliveryBoyController (10) | sidebar only | `riders.view/create/edit`, `riders.withdrawals` |
| settings.general | Site Settings → General / Social / Contact | GeneralSetting (8), SocialMedia (8), Contact (6) | yes | `settings.general`, `settings.social`, `settings.contact` |
| settings.seo | SEO Settings, Sitemap Settings | SeoSetting (2), Sitemap (2) | sidebar only | `settings.seo`, `settings.sitemap` |
| settings.email | Email Settings | EmailSettingController (2) | none | `settings.email` (moves out of `.env`, see §5) |
| settings.tracking | Tracking & Pixels → Tag Manager / Pixel / TikTok | TagManager (8), Pixels (8), TiktokPixels (8) | sidebar only | `settings.tracking` |
| settings.integrations | API Integration → Payment Gateway / Manual Payment / SMS Gateway / Courier API / Steadfast / Facebook CAPI | ApiIntegration (11), ManualPaymentGateway (4), SteadfastSettings (2), FacebookCapiSetting (2) | none | `settings.payment_gateways`, `settings.sms_gateway`, `settings.courier`, `settings.facebook_capi`; secrets shown masked |
| settings.fraud | Fraud API Settings | FraudSettingController (2) | none | `settings.fraud_api` |
| settings.orders | Order Restriction, Order Status | OrderRestrictionSetting (2), OrderStatus (8) | sidebar only | `settings.order_restriction`, `settings.order_status` |
| settings.ip_block | IP Block | CustomerManageController ip_block | sidebar only | `settings.ip_block` |
| settings.delivery | Delivery Locations, Shipping charges | DeliveryDivision (6), DeliveryDistrict (6), DeliveryThana (8), ShippingCharge (8) | yes | `settings.delivery_locations` |
| settings.cache | Clear Cache | closure `admin.clear.cache` (runs `optimize:clear` for the whole server) | sidebar only | merchants: `settings.clear_cache`, which clears **only their store's cache keys**. The server-wide version is system-only |
| system only | Cron Job, Error Log, Backup Management, hidden super login | CronJobController (5), ErrorLogController (3), BackupController (7), SuperLoginController, `/super/7575/clear` | partial | platform permissions only; never offered to merchants |
| out of scope | Vendors, Resellers (switched off) | Vendor* (15), Reseller* (17) | none | not in any plan until you decide (question 3) |

Not on the sidebar but needing a check: order invoice/print and PDF routes, product/customer exports, file downloads (`complaints.attachment`, digital downloads, backups), all bulk actions on the orders list, and the 2 admin closures in `routes/web.php`. Phase 2 adds a test that lists every dashboard route and fails if one has no permission.

## 4. Tables — store-owned or platform-wide

130 tables. Under the recommended design (§6, separate database per store), every table below except the "platform/system" group simply stays in each store's database, so no `merchant_id` is needed. Under the one-database design, every "store-owned" table needs `merchant_id`.

**Store-owned (≈110 tables)**
- Catalog: products, productimages, productcolors, productsizes, product_variant_prices, product_wholesale_prices, product_slug_redirects, product_weights, product_life_stages, product_flavors, categories, subcategories, childcategories, brands, colors, sizes, kitten_packs, kitten_pack_items, kitten_pack_addons, wholesale_products, wholesale_product_images, campaigns, campaign_product, campaign_reviews
- Orders & delivery: orders, order_details, order_statuses, order_purpose_changes, admin_order_seen, incomplete_orders, carts, payments, shippings, refunds, coupons, courier_parcels, courier_tracking_events, courier_settings, courierapis, digital_downloads, reward_point_transactions, shipping_charges, districts\*, thanas\*, divisions\*, upazilas\*, legacy_district_areas\*, delivery_boys, delivery_boy_wallet_transactions, delivery_boy_withdrawals, delivery_boy_salary_payments, delivery_boy_password_resets
- Customers: customers, customer_addresses, customer_password_resets, wishlists, reviews, complaints, contact_messages, newsletter_subscribers, blog_comments, ip_blocks, search_misses, personal_access_tokens (customer app tokens)
- Stock & money: inventory_stocks, inventory_movements, purchases, purchase_items, purchase_logs, suppliers, supplier_payments, expenses, expense_logs, fund_transactions, fund_transaction_logs, fund_reconciliations, liquid_balance_snapshots, accounting_cleanup_runs
- Content & marketing: banners, banner_categories, blogs, blog_slug_redirects, create_pages, popups, testimonials, social_media, contacts, general_settings, seo_settings, ecom_pixels, google_tag_managers, tiktok_pixels, facebook_capi_settings, facebook_page_settings, ads_analytics_settings
- Gateways: payment_gateways, manual_payment_gateways, sms_gateways
- Staff & HR: users (store staff), password_resets, password_reset_otps, roles, model_has_roles, model_has_permissions, role_has_permissions, employees, employee_attendances, employee_leaves, employee_salaries, employee_salary_payments, employee_bonuses
- Vendor/reseller (disabled): vendors, vendor_wallets, vendor_wallet_transactions, vendor_withdrawals, reseller_deposits, reseller_landing_pages, reseller_landing_products, reseller_landing_contact_messages, reseller_landing_newsletter_subscribers, reseller_wallet_transactions, reseller_withdrawals

\* Delivery-location tables hold a per-store `delivery_charge` and `status`, so each store needs its own copy (520 thanas, 64 districts). In a one-database design, the clean way is a shared geography list plus a per-store charges table.

**Platform/system**
- migrations, failed_jobs
- permissions — becomes the code-defined central list (seeded, read-only)
- cron_job_settings, backup_logs, google_drive_backup_connections — server tools, system admin only
- versions, stolen_reports — leftovers of an old licence system, no code uses them

**New platform tables** — see §7.

## 5. Things that need merchant separation

**Hard-coded brand values** (the codebase is a Bilai Ghor fork; "Eco Earth BD" itself is hard-coded only once, in the homepage "Why Choose Eco Earth BD?" heading)
- 190 "Bilai Ghor" mentions in about 40 files. Worst: `details.blade.php` (33 — product page title "… Price in BD | Bilai Ghor", meta description, schema.org seller name), `legal.blade.php` (14), `return-policy.blade.php` (12), `checkout.blade.php` (12), `index.blade.php` (11), `master.blade.php` (11), customer account pages, `GoogleDriveBackupService` (8), the product import template, and emails.
- Domain `https://bilaighor.bd` in `config/sitemap.php`, the legal and return-policy canonicals, and the homepage schema; `info@bilaighor.bd` in `config/mail.php` and the homepage; fallback phone 01997900505 on the homepage and in the kitten-pack FAQ; `bilaighor.bd` canonical redirects in `.htaccess`.
- **This is a live bug today:** ecoearthbd.com product pages tell Google the seller is "Bilai Ghor".

**Settings written into the shared `.env` file**
- EmailSettingController writes MAIL_* to `.env`; ApiIntegrationController writes UDDOKTAPAY_API_KEY/URL; GeneralSettingController writes APP_NAME. With many stores these must move to per-store database settings, read at runtime.

**Secrets stored as plain text**
- sms_gateways.api_key/auth_value/password_g, courierapis.api_key/secret_key/client_secret/password/token, payment_gateways.app_key/app_secret/password, facebook_capi_settings.access_token. Only the Google Drive tokens are encrypted today.

**Queries a central filter would not see** (matters only for the one-database design)
- `DB::table(` 46 calls in 21 files (OrderController, ProductController, FrontendController, InventoryService, AccountingSummaryService, ProductSearchService, RoleController, …); `selectRaw` 39, `DB::raw` 32, `whereRaw` 12, joins 11, `DB::select` 1.
- `GeneralSetting::first()`-style "single row" reads: GeneralSetting 48, PaymentGateway 21, Contact 15, Courierapi 10, SmsGateway 9.

**Caches** (file cache with global keys): `general_setting`, `menu_categories`, `side_categories`, `common_menu`, `frontend_homepage_v1/v2`, `product_details_*`, `pixels_list`, `tiktok_pixels_list`, `gtm_code_list`, `facebook_capi_settings`, `shipping_charges_active`, `redx_areas_all`, `ads_analytics_*`, `ip_block_*`, `courier-refresh:*`. "Clear Cache" runs `optimize:clear` for the whole server.

**Scheduled tasks** (`routes/console.php`): `sitemap:generate` daily, `backup:database-to-drive` daily, `backup:prune-local` hourly, `courier:prune-payloads` daily, `courier:check-status` every 1–60 min (polls couriers with the store's credentials). Each must run per store with that store's credentials, or stay system-only (backups).

**Incoming webhooks and callbacks** (must keep working while a store is locked): `api/steadfast/webhook`, `api/redx/webhook`, `api/pathao/webhook`, and payment returns for AamarPay, UddoktaPay (verify/IPN), Shurjopay, bKash. Today each URL is global, so each store must register its own domain's URL with the courier, or the URL carries a store key.

**Files**: everything goes to `public/uploads/<type>/` (product, banner, settings, blogs, …) plus `storage/app/private` (backups, digital files). Per store: `public/uploads/<store>/…` or a per-store disk.

**Other**: hardevine cart in session (separated by domain); sessions per domain unless `SESSION_DOMAIN` is set; mail sender and SMS account per store; mobile app API has no store context except the domain it calls.

## 6. Design recommendation: separate database per store

The prompt prefers one database with `merchant_id`. After the inspection, I recommend **one central "platform" database plus one database per store**, with the same single codebase. Reasons, from this code:

1. **Isolation by construction.** The code assumes one store everywhere: 48 `GeneralSetting::first()` calls, about 140 raw or query-builder spots, ~25 global unique indexes (coupon code, invoice number, slugs, customer phone/email in validation), global cache keys, whole-database backups. With a database per store, none of those can leak, and a forgotten filter cannot show another store's data.
2. **Much smaller and safer Phase 1.** One database would mean `merchant_id` on ~110 tables, a scope on ~110 models, rewriting ~25 unique rules, hand-fixing ~140 raw queries, Spatie "teams", and per-store copies of 1,100+ location rows, all on code with weak tests.
3. **Eco Earth BD moves with zero data changes.** Its current database becomes store #1's database; IDs, slugs and URLs stay identical (test 15 is nearly automatic).
4. **Per-store backups and exports become possible.** Today's Google Drive backup dumps the whole database, which in one shared database could never be offered to a merchant.

Costs, honestly:
- Every new store needs a new MySQL database. On cPanel, the system admin creates it in "MySQL Databases" (or we call the cPanel API with a token), and our "create merchant" screen stores its credentials (encrypted).
- Each schema change runs once per store database: a "run migrations for all stores" command with a per-store result list.
- Platform-wide numbers (usage per store) are gathered by visiting each store database; fine for tens of stores, slower for hundreds.
- Shared hosting plans often limit the number of databases.

Choose one database instead if you expect hundreds of stores soon or your host caps databases at a low number. I'll plan either way; question 1 asks you to choose.

## 7. Proposed database changes (for the recommended design)

**New central database `platform`:**
- `merchants` — name, slug, status (active/suspended), suspended_at, suspend_reason, db connection details (encrypted), timezone, created_by
- `merchant_domains` — merchant_id, host (unique), type (subdomain/custom), is_primary, verified_at
- `plans` — name, price, length_days, max_staff, max_products, is_active
- `plan_permissions` — plan_id, permission
- `merchant_permission_overrides` — merchant_id, permission, allowed (add/remove single items)
- `subscriptions` — merchant_id, plan_id, starts_on, ends_on (null = no end date), grace_days, price, kind (paid/trial/manual/extension), reason, created_by; never updated in place, new row per period
- `subscription_payments` — merchant_id, method, amount, transaction_id, status (pending/approved/rejected), submitted_by, decided_by, decided_at, subscription_id; unique (method, transaction_id); approval applied once inside a transaction with a row lock
- `subscription_reminders` — subscription_id, days_before, channel, sent_at; unique so each goes out once
- `platform_users` + Spatie tables on the platform connection — system admin / system staff, 2FA secret
- `activity_logs` — merchant_id (nullable), actor, impersonator, action, subject, old/new values (secrets stripped), ip, created_at; insert-only (no update/delete in the app; a DB trigger or grants enforce it on production)
- `impersonation_tokens` — one-time, short-lived "log in as merchant" tokens with reason

**Each store database (existing schema, plus):**
- `users`: `is_store_owner` flag (merchant admin), `deactivated_at`, `invited_at`; `user_invitations` (one-time expiring links)
- Spatie tables reused for store roles; old permission names mapped once to the new `module.action` names (Admin → store owner, Super Viser → Manager, Salesman → Order Processor); orphan vendor/reseller/customer role rows cleaned
- New `store_settings` (key/value) for mail sender and anything now in `.env`
- Secret columns switched to Laravel `encrypted` casts, with a one-time data migration
- `merchant_id` is not needed inside a store database

## 8. Main risks

1. **Hosting.** No SSH means migrations and per-store commands cannot be run safely on production; wildcard subdomains need wildcard DNS plus a wildcard SSL certificate; each custom domain needs adding in cPanel plus SSL; `fileinfo` is missing. A VPS (or a cPanel plan with SSH and wildcard support) is close to a requirement before Phase 1 reaches production. Local development can start now.
2. **Deny-by-default will hide things.** 449 admin routes have no permission today. When Phase 2 turns on deny-by-default, any page we miss stops working for staff; the "all routes have a permission" test is what catches that.
3. **The current admin login lets any role in.** Until Phase 2, any account with any role can open every unchecked admin page.
4. **Courier and payment callbacks.** They must find the right store (by domain or a store key in the URL) and keep saving while a store is locked; a mistake loses delivery or payment updates.
5. **Settings in `.env`, plain-text secrets, Bilai Ghor leftovers.** All must be fixed before a second store exists, or one store's email/payment settings would apply to another.
6. **No working test database.** The existing tests can't run yet; Phase 1 starts by creating a local test database (no live data).
7. **Two codebases.** Bilai Ghor runs from a separate copy; fixes made here won't reach it unless it later becomes a store on this platform.

## 9. Conflicts between the prompt and the code

1. **"Give me production steps" vs no terminal.** Migrations need SSH or a hosting change (see risk 1). I recommend getting SSH or moving to a VPS; a password-protected web "run migrations" page is the fallback, and I don't recommend it.
2. **Merchant subdomains** need wildcard DNS + SSL, which this cPanel account may not allow.
3. **Settings → Clear Cache** today clears the whole server (`optimize:clear`) → system only; merchants get a "clear my store's cache" version.
4. **Not in the prompt's menu list:** Backup Management (whole database → system only, or per-store backup under the recommended design), Error Log (server log → system only), Users → Permissions (permission editor → removed, list lives in code), Vendors, Resellers, Delivery riders, Kitten Packs, Live Ads Result, Facebook Page Post, HR submenus. All are covered in §3.
5. **Two-factor login** has no package today; it needs one new dependency (Google Authenticator style, e.g. `pragmarx/google2fa`).
6. **Permission names.** Existing names are `order-list` style; the prompt wants `orders.view`. I'll map old to new once and drop the old names.
7. **"Find the merchant from the logged-in user for the dashboard."** Today the dashboard lives at the store's own domain (`/admin`). Proposal: keep that, and reject any user whose store does not match the domain's store. The system admin panel gets its own address on the platform domain.

## 10. Decisions (owner's answers, 2026-12-26)

1. **Database design: a separate database per store**, plus one central platform database. About 10 stores expected in the first year.
2. **Hosting: get SSH and wildcard subdomains on the cPanel account before going live.** Platform domain: **mamunshaque.com**. Stores get `<store>.mamunshaque.com`. The system admin panel gets its own address on the same domain, fixed in Phase 4 (proposed: `admin.mamunshaque.com`). ecoearthbd.com stays as Eco Earth BD's own domain.
3. **Vendor, reseller and mobile app: remove them from the site completely.** This changes the recommendation. It is done as its own step, Phase 1b, after Phase 1. Their code, routes, menus and screens are removed. Their tables and data stay until decided separately, because dropping tables is a schema change that needs the owner's yes. The courier webhooks and payment callbacks in `routes/api.php` stay.
4. **Eco Earth BD gets an end date** (not "no end date"). Answered in plain words on 2026-12-27:
   - **End date: 1 year from the launch date.** The launch date is set and changed from the system admin dashboard, so it must not be fixed in code. Starting value for now (owner, 2026-12-27): launch 2026-12-27, end 2027-12-27. The subscription row is `starts_on` = launch date, `ends_on` = launch date + 1 year.
   - **When it ends: admins can only view** (read-only store admin, no saving), **and they get a reminder** before the end date. The shop front behaviour and the reminder days follow the Phase 2 store-lock rules.
   - **Today's main admin login (user #1) becomes Eco Earth BD's store owner.**
   - **The company gets its own separate system admin logins**, kept in the platform database and used on the system admin panel, not inside any store. The hidden `/super/7575` login is removed (owner confirmed 2026-12-27; done in Phase 1b).

## 11. Order of work

- Phase 1 on branch `saas/phase-1`, from `master` at 926749b. Detailed plan: `docs/superpowers/plans/2026-12-26-saas-phase-1-merchant-separation.md`.
- Phase 1b (remove vendor, reseller and mobile app) next, on its own branch, so the two can be reviewed separately.
- Then Phases 2–6 as in the prompt.

## 12. Phase 1 result (2026-12-27)

### What changed

- **Platform switch.** `PLATFORM_ENABLED` (default `false`). While it is `false`, the site behaves as before: one store, one database, settings from `.env` where none are saved.
- **Platform database.** A separate database (`PLATFORM_DB_DATABASE`) holds two tables: `merchants` (one row per store, with its database name; the database password is encrypted) and `merchant_domains` (the host names each store answers on).
- **Store by host name.** With the platform on, every request is matched to a store by its host name. An unknown host, a reserved name (`www`, `admin`, `api`, `mail`, …) or the bare platform domain gets a plain 404. If the platform database is down, the site answers 503 instead of guessing.
- **Kept apart per store:** database, cache, session files and session cookie, private files folder, sitemap, robots.txt, mail settings, site name and URL. A login at one store is not valid at another, even with a copied cookie.
- **`merchant:create`** adds a store: either a new empty database (shared schema, location lists, roles; one admin, password asked without echo) or an existing database (`--existing`, nothing in it is changed).
- **`merchants:run <command>`** runs a command for every active store. The schedule (sitemap, courier status, payload pruning) now runs per store.
- **No more writing to `.env`.** Email settings, the Pathao webhook secret, UddoktaPay and the app name are saved in each store's database (`store_settings` table, secrets encrypted). `store-settings:import-env` copies today's `.env` mail values into the store once.
- **Secrets encrypted.** Payment, courier, SMS and Facebook keys and passwords are stored encrypted. Settings pages never show a saved secret: the field is empty with the hint "Saved — leave blank to keep", and saving it blank keeps the old value.
- **Two schema changes** in each store database: a new `store_settings` table, and the secret columns widened to `TEXT` (encrypted text is longer).

### Tests

Full suite on the test databases (2026-12-27): **314 tests, 1549 assertions, 57 errors, 17 failures.** The 74 failing tests are exactly the 74 that failed before Phase 1 (baseline 272 tests, 57 errors, 17 failures); none is new. They expect sample data the schema-only test copy does not have. The 42 new Phase 1 tests (`tests/Feature/Platform`) all pass: store per host with the same product slug, SKU, coupon and phone in two stores; other store's IDs give 404; admin of one store is not admin of the other; a copied session cookie is refused; cache, sitemap, robots.txt and mail settings per store; unknown and reserved hosts 404; platform database down gives 503; platform off behaves as before; new-store provisioning and rollback; `merchants:run`; secrets encrypted, never printed, kept when left blank; old plain-text secrets still readable; webhook secrets differ per store.

Checked by hand on this PC through Apache: `eco.localhost` and `ecoearth.saas.localhost` show Eco Earth BD; `demo.saas.localhost` is an empty store and gives 404 for an Eco product; `x.saas.localhost`, `admin.saas.localhost` and `saas.localhost` give 404; a demo admin session is refused at Eco Earth; each store's `/robots.txt` and `/sitemap.xml` are its own. Every table in local `sass_eco` has the same row count as before Phase 1, apart from `migrations` (+2) and the new `store_settings`.

### Known limits

- **`APP_KEY` must never change** from now on. The encrypted secrets and the store database passwords can only be read with the key that wrote them. Keep a copy of `.env` somewhere safe.
- Every user is logged out once after the switch (sessions move to per-store folders and cookies).
- A secret cannot be cleared by emptying its field (empty means "keep"). Type a new value instead.
- `courierapis`, `payment_gateways`, `sms_gateways` and `google_tag_managers` use the old MyISAM engine, which ignores transactions. Converting them to InnoDB is a schema change; not done without your yes.
- The home page still has cat-shop default text from the old theme ("Cat Food, Litter & Accessories", "How is Your Cat Doing?") when a store has no SEO title. Eco Earth BD has its own title, so it is not affected; new stores are. Fixed in Phase 1b (§13).
- `config/mail.php` still has a third-party default mail server (`mail.digitaltoolsbd.com`); unchanged. The Pathao integration header in `config/courier_tracking.php` is Pathao's fixed value (the same for every merchant), so every store sends it back unless it has its own setting.
- **Before a second real store (blockers, planned for Phase 2):** the Error Log page shows the one shared server log, which includes courier webhook payloads with customer names, phones and addresses, to every store's admin. It must become system-admin only. (Courier webhook secrets are already per store: new stores get their own RedX token and Pathao signature; Eco Earth BD keeps the ones already registered.)
- Upload folders, the Clear Cache button and Google/Facebook login are shared on purpose for now (see "Not in Phase 1" in the detailed plan).

### Production steps (Eco Earth BD only; do not add a second real store before Phase 6)

Needs SSH on the cPanel account. Run everything in the folder the site is deployed to (`~/public_html/eco`). `<prefix>` is your cPanel database prefix.

1. **Back up.**
   - cPanel → Backup → download the Eco Earth BD database (or phpMyAdmin → Export → Quick → SQL).
   - Download `.env`, `storage/app` and `public/uploads`.
   - Write down the commit that is live now: cPanel → Git Version Control → Manage → "HEAD Commit", or `git log -1 --format=%H` over SSH.
2. **Create the platform database.** cPanel → MySQL Databases → create `<prefix>_platform`, and add the site's database user to it with ALL PRIVILEGES.
3. **Maintenance mode:** `php artisan down`
4. **Deploy** the merged `master` with cPanel Git Version Control (Update from Remote, then Deploy HEAD Commit). No new Composer packages in Phase 1.
5. **Add to `.env`** (keep `APP_KEY` exactly as it is):
   ```
   PLATFORM_ENABLED=false
   PLATFORM_DOMAIN=mamunshaque.com
   PLATFORM_DB_DATABASE=<prefix>_platform
   ```
   Add `PLATFORM_DB_USERNAME` / `PLATFORM_DB_PASSWORD` only if the platform database uses a different user than `DB_USERNAME`.
6. **Over SSH, in this order:**
   ```
   php artisan config:clear
   php artisan cache:clear
   php artisan migrate --force
   php artisan migrate --database=platform --path=database/migrations/platform --force
   php artisan merchant:create ecoearth "Eco Earth BD" --database=<eco database name> --domain=<site domain> --domain=www.<site domain> --domain=ecoearth.mamunshaque.com --existing
   php artisan merchants:run store-settings:import-env --merchant=ecoearth
   ```
   `migrate --force` adds `store_settings` and encrypts the existing secrets. Register every host name the site is reached on; `www.` is a separate host.
7. **Switch on:** set `PLATFORM_ENABLED=true` in `.env`, then:
   ```
   php artisan config:clear
   php artisan merchants:run sitemap:generate
   rm -f robots.txt sitemap.xml
   php artisan up
   ```
   (`robots.txt` and `sitemap.xml` in the site folder are now served by the app per store; old copies there would be served instead.)
8. **Check:**
   - Home page, a product page, checkout up to the payment step.
   - Admin login; Settings → Email, Payment, Courier, SMS pages open and show "Saved — leave blank to keep" where keys exist.
   - Send a test email.
   - `/robots.txt` names this site's sitemap; `/sitemap.xml` lists this site's URLs.
   - A courier webhook arrives (or "Check status" works) after the next courier update.
   - The cron line for `schedule:run` stays as it is.

**Rollback** (if a check fails). Go down the steps only as far as needed; steps 1 and 2 lose no orders.

1. **Switch the platform off:** set `PLATFORM_ENABLED=false` in `.env`, then `php artisan config:clear`. The new code keeps working as one store and still reads the encrypted secrets. Users are logged out once more.
2. **Put the old code back without losing orders:**
   ```
   php artisan down
   php artisan migrate:rollback --force
   ```
   First check `php artisan migrate:status`: the highest batch number must hold only `2026_12_26_100000_create_store_settings_table` and `2026_12_26_100100_encrypt_store_secrets`. This undoes only that batch (step 6): it decrypts the secrets back to plain text and removes `store_settings`. Then, in `~/repositories/eco` (the cPanel repository; the deployed folder is not a git repository): `git checkout <commit from step 1>`, and in cPanel → Git Version Control → Deploy HEAD Commit. Your deploy copies files but never deletes them, so the Phase 1 files stay on disk unused. Put back `robots.txt` from the step 1 file backup, then `php artisan config:clear` and `php artisan up`. Afterwards `git checkout master` in `~/repositories/eco` again.
3. **Last resort, loses orders placed since step 7:** restore the database from the step 1 backup (phpMyAdmin → select the database → drop all tables → Import), and the `.env` from step 1, then do the code part of step 2.

The `<prefix>_platform` database can stay in every case; the old code does not use it.

## 13. Phase 1b result (2026-12-27)

Branch `saas/phase-1b`, made from `saas/phase-1`, so Phase 1 must go live first (or together). No database change: no migration, no table or column removed, no data changed.

### What changed

- **Mobile app API removed.** All of `routes/api.php` (`/api/v1/...`, `/api/v1/mobile/...`), its controllers and `user.apk` are gone. Sanctum stays installed (the server's `vendor/` folder is uploaded by hand), but nothing uses it. Deleting a customer still clears their old app tokens.
- **Hidden `/super/7575` login removed**, with `/super/7575/clear`. Admins clear caches from the admin panel's Clear Cache link (`/admin/clear-cache`).
- **Vendor marketplace removed:** vendor panel, vendor registration, vendor shop pages (`/shop/{slug}`, `/sellers`), vendor cards and the Sellers link on the shop, admin Vendors / Verifications / Withdrawals, vendor earnings on delivered orders, the `vendor:wallets:init` command. The admin "vendor products" list (`products/manage`) now opens the normal product list; the product list shows every product. The admin "wholesale products" screens were vendor submissions and never had pages (they gave an error), so they are removed; wholesale price tiers on normal products stay.
- **Reseller programme removed:** reseller panel, reseller registration, reseller landing pages (`/r/{slug}`) and their custom domains, admin Resellers / Verifications / Withdrawals / Deposits / Reseller Orders, reseller wallet credit on delivered orders and the delivery-charge deduction on cancelled ones, UddoktaPay wallet deposits. Old orders that were reseller orders still show their customer total on the invoice, print and process pages.
- **Login:** the customer login takes a customer phone or email, or an admin email. Any account that still has a vendor or reseller role (from before) is logged out at the admin gate and cannot log in. The Testimonials and Kitten Pack admin screens now go through the same admin gate (before, any logged-in account could open them). Payment returns always go to the normal order-success page.
- **Shop default text** no longer talks about cats: home page title and description (when no SEO title is set), brands page, blog page heading. A commented-out "How is Your Cat Doing?" block on the home page is deleted.
- **Where the courier webhooks live:** §10 said they are in `routes/api.php`; they are in `routes/web.php` (`/api/redx/webhook`, `/api/steadfast/webhook`, `/api/pathao/webhook`) and keep working.

### Tests

New: `tests/Feature/RemovedFeaturesTest.php` (10 tests): mobile API gone, super login gone, vendor/reseller pages 404 even with the old switches on, no code points at removed features, old vendor/reseller accounts refused at the admin gate, courier status change on an old reseller order works, admin product pages work, deleting a customer clears app tokens, webhooks and payment callbacks stay, no cat-shop default text.

Full suite (2026-12-27): 324 tests, 1618 assertions, 57 errors, 17 failures. The 74 failing tests are exactly the 74 that already failed before Phase 1, test for test; no new failures, none fixed. `RemovedFeaturesTest`: 10/10 pass. The count leaves out `tests/Feature/ExampleTest.php` (2 tests), which the test script skips because it fails on any test database without a general settings row; it failed the same way before Phase 1. With it, the suite is 326 tests and 75 failing.

### Hand-check (done locally through Laragon, 2026-12-27)

Shop home, brands, blog, shop, a product page, customer login and register, admin login: 200. With a product in the cart, `/customer/checkout` shows the order form. Demo store admin: dashboard, product list, pending products, wholesale price list, orders, customers, users, refunds: 200; `products/manage` sends you to the product list. `/vendor/dashboard`, `/reseller/dashboard`, `/r/demo`, `/sellers`, `/shop/demo`, `/super/7575`, `/api/v1/app-config`, `/api/v1/mobile/products`, `/user.apk`, `admin/vendors`, `admin/resellers`, `admin/reseller-orders`, `admin/wholesale-products`: 404.

To check it yourself: open the shop, put a product in the cart and go to checkout; log in to the admin and open Products, Orders and Customers; then open `/vendor/dashboard`, `/super/7575` and `/api/v1/app-config` and see "not found".

### Production steps

1. **Backup.** In cPanel File Manager, select `public_html/eco` → Compress → Zip, and download the zip. The database does not change in this phase, but take the usual phpMyAdmin export anyway if Phase 1 goes live at the same time.
2. Merge `saas/phase-1` and then `saas/phase-1b` into `master` on your computer and push (you do this; I do not push).
3. cPanel → Git Version Control → Manage → Pull or Deploy → Update from Remote → Deploy HEAD Commit. Straight after, log in to the admin and click Clear Cache (or open `/admin/clear-cache`), so the server stops using the old saved route list before you delete files in step 4.
4. **Delete the removed files by hand.** The cPanel deploy copies files but never deletes them, so the removed files stay on the server until you delete them. In File Manager, inside `public_html/eco`, delete:
   - `user.apk` (it can be downloaded from the site until deleted)
   - `routes/api.php`
   - folders `app/Http/Controllers/Api`, `app/Http/Controllers/Vendor`, `app/Http/Controllers/Reseller`
   - in `app/Http/Controllers/Admin`: `VendorController.php`, `VendorVerificationController.php`, `VendorWithdrawalController.php`, `ResellerController.php`, `ResellerDepositController.php`, `ResellerOrderController.php`, `ResellerVerificationController.php`, `ResellerWithdrawalController.php`, `SuperLoginController.php`, `WholesaleProductController.php`
   - in `app/Http/Middleware`: `VendorMiddleware.php`, `ResellerMiddleware.php`, `ResellerCustomDomain.php`, `DisableLegacyCommerceFeatures.php`
   - in `app/Models`: `Vendor.php`, `VendorWallet.php`, `VendorWalletTransaction.php`, `VendorWithdrawal.php`, every file starting with `Reseller`, `WholesaleProduct.php`, `WholesaleProductImage.php`
   - `app/Helpers/ResellerOrderHelper.php`, `app/Console/Commands/InitializeVendorWallets.php`, `config/business.php`
   - folders `resources/views/reseller`, `resources/views/backEnd/vendor`, `resources/views/backEnd/reseller`, `resources/views/backEnd/reseller_orders`
   - in `resources/views/vendor`: everything **except** the folders `mail`, `notifications` and `pagination` (those are Laravel's own email and page-number templates and must stay)
   - `resources/views/frontEnd/layouts/pages/vendor-shop.blade.php`, `resources/views/frontEnd/layouts/pages/sellers.blade.php`, `resources/views/backEnd/product/index.blade.php`, `resources/views/backEnd/auth/super-login.blade.php`
   Leaving one of these behind does not break the site (nothing loads them any more), except `user.apk`, which stays downloadable.
5. Click Clear Cache once more.
6. Check: home page, a product page, checkout with a product in the cart, admin dashboard, Products, Orders; `/vendor/dashboard`, `/super/7575`, `/api/v1/app-config` and `/user.apk` show "not found".

### Rollback

No database change, so rollback is files only.

1. **Quick:** in File Manager, delete `public_html/eco` contents and extract the step 1 zip there (keep `.env` from the zip). Then Clear Cache.
2. **Through git:** on your computer, `git revert -m 1 <merge commit of saas/phase-1b>` on `master`, push, and Deploy HEAD in cPanel. The deploy puts the removed files back.

The vendor and reseller tables and data are still in the database, so going back loses nothing.

## 14. Phase 2 result (2026-12-27)

Branch `saas/phase-2`, made from `saas/phase-1b`, so Phases 1 and 1b must go live first (or together). Tables of the stores are not changed. A store's database gets rows only (new permission names and five staff roles). The platform database gets two new tables: `merchant_permission_overrides` and `platform_users`.

### What changed

- **One list of permissions** (`app/Access/PermissionCatalog.php`) names every menu item and action and the pages each one opens. Every dashboard page is checked against it on the server. A page that is not on the list is refused for everyone, and a test names it.
- **Order of the check:** the account is active → the store still has the item → the person is the store owner, or their role or personal permissions include it. It is read fresh on every click, so a change or a deactivation works at once.
- **Store owner:** the "Admin" role, and user #1 as before. Has everything the store has.
- **System admin can take a menu item or action away from one store**, and everybody in it loses it, the owner too. Giving it back brings back the earlier staff settings. Until the Phase 4 screen exists: `php artisan merchant:access <store> --remove="coupons.*"` and `--allow="coupons.*"`.
- **Server tools** (backups, error log, cron jobs, whole-server cache) are never available to a store while the platform is on. This closes the shared Error Log problem from §12.
- **Ready-made roles in every store:** Manager, Order Processor, Inventory Staff, Marketing, Accountant. Existing roles (Super Viser, Salesman) keep their names and staff, and their old permissions are converted. The old rows stay in the database, unused, so going back is easy.
- **Role and staff pages:** a grouped list of tick boxes, showing only what you may give. Nobody can give more than they have, change their own role or status, change someone with more access than themselves, or touch an owner unless they are an owner. The names Admin, vendor and reseller cannot be used for a new role. A role in use cannot be deleted. One person can get extra permissions on top of their role.
- **Menu, dashboard cards, buttons and forms** a person cannot use are hidden or locked. The server refuses them anyway.
- **System accounts** (`platform_users`) are separate from every store and have their own login guard. A store account can never become one. Their login page and panel come in Phase 4; `php artisan platform:user-create` makes one.
- **The permission editor page is removed.** The list is fixed in code.

### Behaviour that is different for staff (owners see no change)

- Without "See full phone numbers", a phone shows as `017******78`, also on invoices, labels and exports.
- Without "Change prices of existing products", price fields are read-only and the saved price is kept.
- Old roles lose a few things the old code only half-allowed: editing or deleting expenses, funds and purchases (and returning a purchased item). An owner can tick these again.
- Accounts whose status is off can no longer log in. Before, the status was not checked.
- New staff passwords need at least 8 characters.
- Email (mail server) settings are for the owner only and cannot be given to staff. Whoever sets the mail server can read the owner's "forgot password" mail. A role that had "email-setting-list" loses the page.
- On manual orders, status, payment and delivery area now need their own permissions, as on website orders. Without them the fields are locked.
- Pay, bank and ID details on the employee pages show only to people who may see salaries or edit employees.
- Turning an account off needs "deactivate staff", also on the edit form.
- Classifying an order's purpose needs its own permission; before, a role named "accountant" could always do it.
- Roles that held only the old `shipping-*`, `social-*` or `setting-*` "list", "create" or "delete" names (without the "edit" one) lose that page. Tick it again on the role if needed.
- "Create Login Account" on the employee form now needs the "add staff" permission and offers only roles you may give. The new login has no password until one is set under Users → Edit. Before, it allowed any role, also Admin, with the fixed password `password123`.

### Security problem found: public `/register` (also in the live code)

Laravel's default sign-up page `/register` was open to everybody. It made an account in the staff table and logged it in to the admin panel, where it could open the staff list, "create user" and the customer list. Fixed on its own branch `fix/public-register` (from `master`, one commit) so it can go live now, without the SaaS work. It is also merged into `saas/phase-2`.

### Tests

New: `tests/Feature/Access/` (46 tests: every dashboard route has a permission, who can open what, prices and phone numbers, menu links, ready-made roles and conversion, staff and role pages, hidden buttons), `tests/Feature/Platform/SystemAccountsTest.php` (7) and `tests/Feature/PublicStaffRegistrationTest.php` (2). All pass.

Full suite (2026-12-27): 381 tests, 2024 assertions, 57 errors, 17 failures. The 74 failing tests are exactly the 74 that already failed before Phase 1; no new failures, none fixed. As in §13, the count leaves out `ExampleTest.php`. `fix/public-register` alone: 275 tests, the same 74 failing. A separate reviewer then checked the whole phase and found nothing critical and six important points; all six are fixed, each with a test.

### Hand-check (done locally through Laragon and Chrome, 2026-12-27)

On the demo store: made a staff account through the form; as Order Processor saw orders, no Delete button and no Users menu, and `/admin/users/manage` gave "No access"; as a view-only person saw no action buttons, locked status and payment boxes and a hidden phone number; took Coupons away from the store and got "no access" on the next click, for the owner too, then gave it back; deactivated the person while logged in and they were logged out on the next click; Error Log and Cron Jobs refused for a store owner.

To check it yourself: open `http://demo.saas.localhost/login` with the demo admin. Roles → open "Order Processor". Users → Create User, give that role, log in as that person in a private window, and compare the menu (the demo store has one sample order, #99001, and one sample product). Then set the person to inactive and click anything in the private window.

### Known limits

- Vendor and reseller roles and accounts are hidden and refused, not deleted.
- There are no plans yet (Basic, Standard, Premium). They come with subscriptions in Phase 3.
- The `platform:user-create` command needs SSH.
- `products.view` shows the purchase price on the product page, and `inventory.view` shows the stock value at cost.
- `customers.edit` includes setting a customer's password.
- Staff who may change an order's status but not its area see an error message on the process page before the status is saved.
- `merchants:run` skips suspended stores. Run `migrate --force` for a store when it is switched on again.
- `/password/reset` (an unused Laravel page) gave an error in the test database before this phase too. The admin's own "forgot password" is a different page.

### Production steps

Needs SSH, in `~/public_html/eco`, after the steps of §12 and §13.

1. **Back up:** export the store database and the platform database in phpMyAdmin (Export → Quick → SQL), and zip `public_html/eco`. Write down the live commit.
2. **Check user #1:** in phpMyAdmin → `users`, the main admin must have `status` = 1. The status is checked from now on; with 0 you could not log in. Also set `status` = 1 for staff who should keep working.
3. `php artisan down`
4. Merge `saas/phase-2` into `master` on your computer and push. Then cPanel → Git Version Control → Update from Remote → Deploy HEAD Commit.
5. Over SSH:
   ```
   php artisan migrate --database=platform --path=database/migrations/platform --force
   php artisan merchants:run "migrate --force"
   php artisan optimize:clear
   php artisan up
   ```
6. **Delete by hand** (the deploy never deletes; leaving them does no harm): `app/Http/Controllers/Admin/PermissionController.php`, folder `resources/views/backEnd/permissions`, `database/seeders/PermissionTableSeeder.php`.
7. **Check:** log in as the main admin and open Dashboard, Orders, Products, Users, Roles. Log in as one staff member and check their menu.

### Rollback

1. `php artisan down`
2. Give anybody who has one of the five new roles another role first; the old code does not know the new permissions. Then:
   ```
   php artisan merchants:run "migrate:rollback --step=1 --path=database/migrations/2026_12_27_000001_convert_staff_permissions.php --force"
   ```
   It undoes only this step, also when Phases 1, 1b and 2 went live together; the saved secrets and settings stay. (Tried on the local demo store, also twice in a row.) It removes the new names and any of the five new role names that nobody has, so if a store already had an unused role called, for example, Manager, make it again. Staff keep their old permissions.
3. In `~/repositories/eco`: `git checkout <commit from step 1>`, then Deploy HEAD Commit in cPanel, `php artisan optimize:clear`, `php artisan up`. Later `git checkout master` there again.
4. The two platform tables can stay; the older code does not use them. If something is still wrong, import the step 1 database backups. This loses orders placed since then.

## 15. Phase 3 result (2026-12-28)

Branch `saas/phase-3`, made from `saas/phase-2`, so Phases 1, 1b and 2 must go live first (or together). The stores' own databases are not changed at all. The platform database gets five new tables (`plans`, `plan_permissions`, `subscriptions`, `subscription_payments`, `subscription_reminders`) and three new columns on `merchants` (`suspended_at`, `suspend_reason`, `expired_access`).

With `PLATFORM_ENABLED=false` nothing of this phase is active.

### What changed

- **Subscription dates.** Each store has periods with a start date, an end date, extra days, plan and price. Dates are whole days in Bangladesh time. The end date is the last day the store works; it locks at 00:00 the next day (or after the extra days). The state is worked out on every click from the dates, so the lock needs no cron job.
- **States:** Not started, Active, Extra days, Expired, Suspended.
- **When a store is locked,** the shop shows "This store is temporarily unavailable" (code 503, so Google keeps the pages). Courier and payment gateway updates still arrive and parcel status checks keep running, so no paid order is lost. Nothing is deleted.
- **Dashboard of a locked store,** a setting per store:
  - `closed` (normal): the owner sees only My Subscription.
  - `view_only` (Eco Earth BD, as you asked): the owner can open every page that only shows something, but cannot save, export or change settings.
  - Staff see a page that says to contact the store owner. A suspended or not-started store always has only My Subscription.
- **My Subscription page** for the store owner: plan, dates, days left, amount, where to pay, a form to send the payment details, and earlier payments with their result. From 30 days before the end, a banner shows on every dashboard page.
- **Payments** wait until the system admin approves them. Approving adds the next period once, even when clicked twice. The same transaction ID cannot be used twice, but the store can send a rejected payment again, for example with the right amount. A renewal continues from the end date, so no paid day is lost; after the store has expired it starts today.
- **History:** a period is never changed. A correction adds a new row with a reason and the old one stays.
- **Plans** decide which menu items a store has, the price, the length, and how many staff accounts and products are allowed. A store without a plan has everything. A smaller plan never deletes anything; it only stops adding more. `merchant:access` (Phase 2) still adds or removes items for one store on top of its plan.
- **Reminder emails** to the store owner 30, 15, 7, 3 and 1 days before the end, each one once. They use the platform's own mail account (`PLATFORM_MAIL_*`), never a store's. Without that account no reminder is sent and an error is logged.
- **`merchants:run`** now includes suspended and expired stores, so they also get database updates (this replaces the note in §14). `--open` leaves them out.
- **New stores** get their first period when they are made: from today for one year unless you say otherwise.

### Commands until the system admin panel exists (Phase 4)

```
php artisan merchant:subscription ecoearth                                    show state and history
php artisan merchant:subscription ecoearth --start=2026-12-27 --length="1 year" --reason="Launch date"
php artisan merchant:subscription shop --end=2028-01-15 --grace=5 --reason="Agreed by phone"
php artisan merchant:subscription shop --trial="14 days" --reason="Free trial"
php artisan merchant:suspend shop --reason="..."          and  --lift
php artisan merchant:payments                             then --approve=12  or  --reject=12 --note="Not received"
php artisan merchant:payments --record=shop --method=cash --amount=12000
php artisan platform:plan Basic --price=5000 --length="1 year" --max-staff=3 --allow="orders.*" --allow="products.*"
```

A change that would close a store right now asks first.

### Decisions I made (tell me if you want another)

1. The first year is 27 Dec 2026 to 27 Dec 2027, both days included. A renewal ends exactly one year later (27 Dec 2028).
2. Renewing during the extra days counts from the end date, not from the payment day.
3. A store with no period at all is locked. Stores that exist when this goes live get one period without an end date, so nothing closes by surprise.
4. The rider panel is closed too while a store is locked. The sitemap job and Facebook events pause.
5. Staff limits count active staff accounts, not owners. Product limits count all products.
6. Reminders go by email only. SMS would need an SMS account for the platform itself.
7. Payment numbers and support contact come from `.env` until Phase 4 has a screen.
8. The activity log table from §7 is left for Phase 4, where the screens that fill it are made. The subscription history is already kept.

### Tests

New: `tests/Feature/Subscriptions/` (87 tests: tables, states and date edges, renewals and corrections, payments, two approvals at the same moment, shop lock, dashboard lock, view only, My Subscription, plan limits, commands, reminders) and new cases for `merchant:create` and `merchants:run`. All pass.

Full suite (2026-12-28): 471 tests, 3244 assertions, 57 errors, 17 failures. The 74 failing tests are exactly the 74 that already failed before Phase 1; no new failures, none fixed. As in §13, the count leaves out `ExampleTest.php`. A separate reviewer then checked the whole phase and found nothing critical and five important points. All five are fixed, each with a test where code changed, and so are the small ones that would bother a user.

### Hand-check (done locally through Laragon and Chrome, 2026-12-28)

On the demo store: active, 13 days left, expired (closed), expired (view only) and suspended; also on phone width and in dark mode. The shop answered 503 when expired. The local Eco Earth BD copy is set to 27 Dec 2026 – 27 Dec 2027, view only.

To check it yourself, start Laragon, open a terminal in the project folder and log in at `http://demo.saas.localhost/login`:

1. `php artisan merchant:subscription demo --start=2026-01-10 --end=2027-01-10 --price=12000 --reason=Test` → reload the dashboard: a yellow bar shows the days left. Open **My Subscription** in the menu.
2. `php artisan merchant:subscription demo --start=2025-12-20 --end=2026-12-20 --reason=Test` (answer `yes`) → the shop `http://demo.saas.localhost` is closed and the dashboard shows only My Subscription.
3. `php artisan merchant:subscription demo --expired-access=view_only` → reload: you can open the pages, but nothing can be saved.
4. In My Subscription, send a payment with any transaction ID. `php artisan merchant:payments` shows its number; `php artisan merchant:payments --approve=<number>` → reload: everything is open again, for one more year.
5. To finish: `php artisan merchant:subscription demo --no-end --expired-access=closed --reason="Test done"`.

### Known limits

- Every change is a command until Phase 4, so it needs SSH on the live server.
- A customer who comes back from the payment page while the store is locked sees "temporarily unavailable", although the payment is saved.
- Staff who are logged in when the store locks are not logged out; they see the "contact your store owner" page on the next click.
- Reminder emails need `PLATFORM_MAIL_*` in `.env` and the cron line for `schedule:run`. The lock itself needs neither.
- The staff limit does not count accounts with the "Admin" role, and changing somebody from Admin to a staff role is not checked. A store that is at its staff limit has to turn one account off before it can add a second owner.
- If a store pays early for a bigger plan, that plan starts with the new period. To give it at once, also run `merchant:subscription <store> --plan=<name> --reason="Upgrade"`.
- A plan's price is used for the next amount, also when the store once had a special price. Approve or record the payment with the agreed amount.
- Found, old, not changed: UddoktaPay's payment notification fails with an error (its code library calls itself wrongly), so UddoktaPay orders are confirmed only when the customer returns to the shop. The Steadfast webhook accepts messages without a token while no token is set.

### Production steps

Needs SSH, in `~/public_html/eco`, after the steps of §12 to §14 (or together with them).

1. **Back up:** export the store database and the platform database in phpMyAdmin (Export → Quick → SQL), and zip `public_html/eco`. Write down the live commit.
2. `php artisan down`
3. Merge `saas/phase-3` into `master` on your computer and push. Then cPanel → Git Version Control → Update from Remote → Deploy HEAD Commit.
4. Add to `.env` (leave out what you do not use; without the mail account no reminders are sent):
   ```
   PLATFORM_PAY_BKASH="01XXX-XXXXXX (Merchant)"
   PLATFORM_PAY_NAGAD=
   PLATFORM_PAY_BANK=
   PLATFORM_SUPPORT_PHONE=
   PLATFORM_SUPPORT_EMAIL=
   PLATFORM_MAIL_HOST=
   PLATFORM_MAIL_PORT=587
   PLATFORM_MAIL_USERNAME=
   PLATFORM_MAIL_PASSWORD=
   PLATFORM_MAIL_ENCRYPTION=tls
   PLATFORM_MAIL_FROM_ADDRESS=
   PLATFORM_MAIL_FROM_NAME=
   ```
5. Over SSH:
   ```
   php artisan migrate --database=platform --path=database/migrations/platform --force
   php artisan optimize:clear
   php artisan merchant:subscription ecoearth --start=2026-12-27 --length="1 year" --expired-access=view_only --reason="Launch date"
   php artisan up
   ```
   Use the real launch date. **Do not use a date in the future for Eco Earth BD:** the live shop would be closed until that day ("Not started"). The command asks before it does that.
   If Eco Earth BD is registered in the same go (§12 step 6), `merchant:create` already gives it one year from today; the command above then corrects the date.
6. **Check:** the shop opens; log in as the owner and open My Subscription: the dates are right. `php artisan merchant:subscription ecoearth` says Active.

### Rollback

1. If only the dates are wrong and the store is closed: `php artisan merchant:subscription ecoearth --no-end --reason="Open again"` opens it at once.
2. To go back to the Phase 2 code: `php artisan down`; in `~/repositories/eco` `git checkout <commit from step 1>`, then Deploy HEAD Commit in cPanel, `php artisan optimize:clear`, `php artisan up`. The new platform tables can stay; the older code does not use them. Later `git checkout master` there again.
3. Only if the new tables must go too, before going back to the old code: `php artisan migrate:rollback --database=platform --path=database/migrations/platform/2026_12_28_000001_create_subscription_tables.php --force`. **This deletes all subscription dates and payments**, so export the platform database first.

## 16. Phase 4 result (2026-12-28)

Branch `saas/phase-4`, made from `saas/phase-3`, so Phases 1, 1b, 2 and 3 must go live first (or together). The stores' own databases are not changed at all.

With `PLATFORM_ENABLED=false` the panel address does not exist and nothing of the panel is active. One thing does change even then: a new password logs that store account out everywhere else.

### What changed

- **System admin panel** at `https://admin.mamunshaque.com`. It has its own login, session and cookie. No store login works there and no panel page opens on a store's address.
- **Two-step login.** Everybody logs in with a password and a six-digit code from an app on the phone (Google or Microsoft Authenticator). The first login sets this up and shows eight recovery codes for a lost phone. A code works once; too many wrong tries are stopped.
- **Overview:** stores by state (active, expiring soon, extra days, expired, suspended, not started), which stores end soon, income by month and year, and payments that wait.
- **Stores:** list with search and state filter; create a store with owner, plan and dates; name, domains, usage; change dates, add a period, suspend and open again; menu access per store; the store's accounts (role, on or off, password link, new account).
- **Payments:** check, approve (by plan, another length or a date) or reject with a note, and record money you received.
- **Plans:** price, length, limits and the list of menu items.
- **System accounts** (your own company): system admins can do everything; system staff only what you tick, with ready-made lists for Support and Billing.
- **Log in as merchant:** opens a store's dashboard as its owner, with a reason, for at most 60 minutes, also when the store is locked. A red banner shows all the time. Passwords, keys, email settings, staff accounts, roles, employee records and subscription payments are closed. The start, everything saved (or tried, when a page failed) and the end are logged with the real person's name.
- **Activity log:** who did what in which store, before and after, time and IP address. Covers panel logins (also wrong passwords and codes), stores, domains, plans, menu access, dates, payments, suspending, accounts and "Log in as merchant", also when done with a command. It cannot be changed or deleted in the app and never contains passwords or keys.
- **Settings:** payment numbers and support contact that store owners see. They replace the `.env` values.
- **Password links:** new owners and system accounts get a link to choose their own password. It works once and for three days. Nobody types a password for somebody else.

### Database changes (platform database only)

One migration, `2026_12_28_000002_create_panel_tables.php`: new columns on `platform_users` for the two-step login, and the tables `invitations`, `activity_logs`, `support_logins` and `platform_settings`. Different from the list you approved in §7:

- `invitations` is one table in the platform database, instead of a `user_invitations` table in every store. The store databases stay untouched.
- `support_logins` takes the place of `impersonation_tokens` and also keeps who visited, when and why.
- `platform_settings` is new, for the Settings page.
- The app refuses to change or delete log lines, but there is no database trigger behind it, because normal cPanel database users may not create triggers. Somebody with phpMyAdmin can still change the table.

### Decisions I made (tell me if you want another)

1. The two-step login is required for every system account and cannot be switched off.
2. Only a system admin may change who can enter a store (new account, role, on or off). System staff with "Create and edit stores" can send a password link to an account, but do not see the link itself.
3. Only a system admin may add, remove or choose the domains of a store. Password links and "Log in as merchant" open on the store's own platform address (`name.mamunshaque.com`) when it has one, because whoever controls another domain could read them.
4. A new password or a new second step for a system account ends its open visits to stores. A new email or password also ends its unused password links.
5. The first account of a store always counts as owner, as before. Its role cannot be changed; it can be switched off when there is another owner.
6. A store always keeps one active owner, and the panel always keeps one active system admin.
7. "Log in as merchant" also closes staff, roles and employee records, because a changed login email is as good as a changed password.
8. A store cannot be deleted from the panel. Suspend it instead.
9. The commands from §15 stay and do the same as the screens.

### Tests

Full suite on the last code of this branch:

```
Tests: 556, Assertions: 4184
Failing: 74, the same 74 as before Phase 1. New failures: none
Blade check: 449 views, 0 with errors
```

85 of these tests are new, in `tests/Feature/Panel/`; all of them pass. The 74 old failures come from the older code of the shop and are not from this work.

A fresh reviewer read the whole phase and found nothing critical, two important points and ten small ones. Ten of the twelve are fixed, each with a test that failed before the fix: system staff could have pointed a store's links to a domain of their own; a wrong date on an early renewal could not be corrected on the panel; and smaller ones in the log, logging out, old password links, accounts with two roles, resets, and two people building in one database at the same moment. The other two are left as they are: staff who may create stores choose the first dates (Known limits), and a new password logs an account out elsewhere even with `PLATFORM_ENABLED=false` (top of this section).

Not tested: real email sending, and the panel on cPanel itself. The tests cannot check Laravel's form protection (CSRF), because Laravel switches it off in tests.

### Hand-check

I opened every page locally in Chrome, wide and on phone width, in light and dark mode, and went into the demo store as merchant and back. This found one real mistake that the tests had missed (the forms on a store's page did not show); it is fixed, and the tests now log in the way a browser does.

To check it yourself, start Laragon and open a terminal in the project folder. The new tables are already in your local platform database.

1. `php artisan platform:user-create you@example.com --name="Your name" --role=admin` and choose a password. This account is only for your computer.
2. Open `http://admin.saas.localhost`, log in, scan the picture with an authenticator app, and save the recovery codes.
3. **Stores → Demo Store → Subscription:** set the last day to yesterday. `http://demo.saas.localhost` is closed. Set it to a later day: it opens again.
4. **Menu access:** take away "Coupons". In the demo dashboard (`admin@demo.saas.localhost`) the menu item is gone after the next click. "Follow the plan again" brings it back.
5. In the demo dashboard, send a payment in My Subscription. On the panel, Payments shows it; approve it and see the new end date.
6. **Demo Store → Log in as merchant**, write a reason. You see the red banner. Try "Change password": refused. Leave the store, then open **Activity log**.
7. **System accounts → New account**, role "System staff", "Tick for Support". Copy the link, open it in a private window, choose a password and log in: only the ticked pages are there.

If a page shows "not found" or an error when you open many tabs at once on your computer, reload it. Laragon's web server on Windows sometimes loses the `.env` values when several pages load at the same moment. The older pages do it too.

### Known limits

- A store's database must be made in cPanel first (MySQL Databases → create it and add the site's database user). The panel then fills it. It refuses a database that already has tables.
- Registering a store that already has a database (`merchant:create --existing`) stays a command.
- A new store's address works only when `*.mamunshaque.com` points to the site and has an SSL certificate. A store's own domain must be added in cPanel too.
- System staff with "Create and edit stores" choose the first dates of a new store themselves, also a trial or no end date. Give that right only to people you trust with it; every new store is in the log.
- During "Log in as merchant" the phone or email of a customer or rider can still be changed. It is logged.
- If the server stops while a new store is being built, its database stays half filled. Empty it in phpMyAdmin and create the store again.
- The panel can go over a plan's staff limit when a system admin adds an account by hand.
- Without `PLATFORM_MAIL_*` in `.env`, password links are not emailed. A system admin can copy the link and send it.
- Older lists inside the store (for example purchase logs) show the owner's name for something saved during "Log in as merchant". The activity log shows the real person.
- Ordinary logins of store staff are not in the activity log yet; the store's own log page is Phase 5.
- Found, old, not changed: the UddoktaPay and Steadfast points of §15.

### Production steps

Needs SSH, in `~/public_html/eco`, after the steps of §12 to §15 (or together with them).

1. **Back up:** export the platform database and the store database in phpMyAdmin (Export → Quick → SQL), and zip `public_html/eco`, `.env` included. Write down the live commit.
2. **Address:** in cPanel → Domains, make sure `admin.mamunshaque.com` (or `*.mamunshaque.com`) exists with the same folder as the shop (`public_html/eco`). In SSL/TLS Status, run AutoSSL and wait until `admin.mamunshaque.com` has a certificate.
3. `php artisan down`
4. Merge `saas/phase-4` into `master` on your computer and push. Then cPanel → Git Version Control → Update from Remote → Deploy HEAD Commit. "Last Deployed SHA" must be the new commit.
5. Over SSH:
   ```
   php artisan migrate --database=platform --path=database/migrations/platform --force
   php artisan optimize:clear
   php artisan platform:user-create <your email> --name="<your name>" --role=admin
   php artisan up
   ```
6. **Log in at once** at `https://admin.mamunshaque.com`, set up the code on your phone and keep the recovery codes somewhere safe. Then make a second system admin under System accounts, so that one lost phone never locks you out.
7. Fill in **Settings** (payment numbers and support contact).
8. **Check:** the Eco Earth BD shop and dashboard work as before; `https://ecoearthbd.com/system/login` shows "not found"; the store page shows the right end date; "Log in as merchant" works and is in the Activity log.

Lost phone and recovery codes: `php artisan platform:user-link <email> --reset-2fa` over SSH.

`APP_KEY` must never change (§12): the two-step login keys are encrypted with it as well.

### Rollback

1. **Close only the panel:** remove the `admin` subdomain in cPanel. The stores are not affected.
2. **Go back to the Phase 3 code:** `php artisan down`; in `~/repositories/eco` `git checkout <commit from step 1>`, then Deploy HEAD Commit in cPanel, `php artisan optimize:clear`, `php artisan up`. The new tables can stay; the older code does not use them. Later `git checkout master` there again. Payment numbers then come from `.env` again.
3. Only if the new tables must go too, before going back to the old code: `php artisan migrate:rollback --database=platform --path=database/migrations/platform/2026_12_28_000002_create_panel_tables.php --force`. **This deletes the activity log, the platform settings and everybody's two-step login**, so export the platform database first.

## 17. Phase 5 result (2026-12-29)

Branch `saas/phase-5`, made from `saas/phase-4`, so the earlier phases must go live first (or together). **No database changes**: no migration, no new table, no new package.

### What changed

- **Dates by system staff** (your answer of 2026-12-29): only the plan's normal length. Free trial, no end date, another length or a fixed date are for system admins. This counts for a new store, an extra period, approving a payment and "Change dates" (never longer than the normal length or than the period already is, no extra days on top).
- **Adding staff:** the owner fills in name, email and role; the person gets a one-time link by email (3 days) and chooses the password. The owner also sees the link once, to copy. The same for a login made in CRM / HR → Employees.
- **Reset access:** a key button in Users → User, and "Send password link" on the edit page. A new link stops the older ones; the old password works until a new one is chosen. The list says "Link not used yet".
- **What one person may do:** the list on the user form shows everything the person can do. Choosing a role ticks what the role has; an item you untick is closed for this person, also when the role has it.
- **Staff list:** shows the role, and how many staff accounts of the plan are in use. A picture is optional; without one a neutral picture is shown.
- **My Subscription:** shows "1 of 3" for staff accounts and products when the plan has a limit.
- **Activity Log** (menu "Team & Access", store owner only): logins, wrong logins, staff made, changed, switched on or off, passwords changed, roles made, changed and deleted, menu access, dates, payments and visits by your company. With who, when, before and after, and filters. It shows only that store's lines and cannot be changed.
- **Roles during "Log in as merchant":** a system admin may change roles, and somebody's role and extra permissions. System staff may not. Names, emails, passwords and the owner's own account stay closed. Buttons that do not work during a visit are now hidden.

### Decisions I made (tell me if you want another)

1. Staff are switched off, never deleted, so old orders and log lines keep their name. The Delete button is gone, also with `PLATFORM_ENABLED=false`.
2. The Activity Log is for the store owner only and does not depend on the plan. It stays open in a "view only" store and is closed in a closed one.
3. A store sees "Platform team" instead of the names and IP addresses of your people, and not the reasons they write for dates or suspending. It does see the reason of a "Log in as merchant" visit.
4. Only the store owner sees a link to copy. Other staff who may edit staff only hear whether the email went out.
5. Your own new password must have at least 8 characters, also with `PLATFORM_ENABLED=false`.

### Bug found by the owner, fixed on 2026-12-29

A new user got the role Manager, and Dashboard, Orders and other items were unticked for them. The person could still open everything. Cause: the list only held *extra* permissions on top of the role, so unticking could never take away something the role has. The check in front of every page was right, but got the wrong answer.

Now an unticked item is saved as "not allowed for this person" (a personal permission row like `off:orders.view`, so no table changed) and goes before the role. It counts for the menu, the page, a typed address, Save and Delete, and for what this person may give to others. Later changes of the role still count, but do not bring an unticked item back. The Activity Log shows it as "not allowed".

Accounts made before this fix have what their role has. Open them once under Users → Edit and untick again. When a system admin changes somebody's role on the panel, the items switched off for that person stay off.

### Tests

Full suite on the last code of this branch:

```
Tests: 591, Assertions: 4467
Failing: 74, the same 74 as before Phase 1. New failures: none
Blade check: 452 views, 0 with errors
```

That is 35 tests more than in Phase 4, mostly in `tests/Feature/Staff/` and `tests/Feature/Panel/StaffDatesTest.php`; all of them pass. The 74 old failures come from the older code of the shop.

**No separate reviewer this time:** I read the whole change again myself, which is weaker than a fresh pair of eyes. It found three things, all fixed with a test that failed first: staff logins tried on the shop's customer form were missing from the log, accounts without a picture showed a broken one, and a visit showed buttons that were refused.

Not tested: real email sending, and Laravel's form protection (CSRF), which is switched off in tests.

### Hand-check

I opened the pages locally in Chrome, wide and on phone width, light and dark: Users, new user, edit, My Subscription, Activity Log, the system staff forms on the panel, and a system admin's visit to the demo store.

To check it yourself, start Laragon:

1. Open `http://demo.saas.localhost/login` and log in as the owner (`admin@demo.saas.localhost`).
2. **Users → User → Create User:** name, email, role, Submit. The yellow box shows a one-time link (emails are not sent from your computer, so it says that the email failed; that is right here). Copy it.
3. Open the link in a private window, choose a password and log in. Only the pages of that role are there. Open the link again: it no longer works.
4. As the owner: "Link not used yet" is gone. Click the key button: a new link appears.
5. Open **Activity Log:** the new account, the logins and the link are there. The person from step 3 does not have this menu item.
6. On the panel (`http://admin.saas.localhost`) make a system account with the role "System staff", ticked for stores and subscriptions, and log in with it in a private window. Open a store → Subscription: "How long" offers only the plan's length. As system admin you still see all choices.
7. As system admin: **Demo Store → Log in as merchant → Users → Roles:** you can change a role. Then look in the Activity Log.

If a page shows an error once when you open it, reload it: that is Laragon losing the `.env` values for a moment (§16).

### Known limits

- Without `PLATFORM_MAIL_*` in `.env`, links are not emailed. The owner copies the link.
- Somebody who may edit staff can change a colleague's login email, and so take over that account. This works only for colleagues with no more rights than they have, never for the owner, and it is in the log.
- System staff who may change subscriptions can still add a period of the normal length without a payment. It is in the log.
- The login form of the shop refuses all staff accounts, as before. Staff log in at `/login`.
- With `PLATFORM_ENABLED=false` nothing is logged, there is no Activity Log page, and staff are still made with a typed password.
- A second step (code on the phone) for store accounts is optional in the prompt (§6). Not built: the owner does not want it for now (2026-12-29).
- Found, old, not changed: the UddoktaPay and Steadfast points of §15.

### Production steps

Needs SSH, in `~/public_html/eco`, after the steps of §12 to §16 (or together with them).

1. **Back up:** export the platform database and the store database in phpMyAdmin (Export → Quick → SQL), and zip `public_html/eco`, `.env` included. Write down the live commit.
2. For emailed links, fill in the `PLATFORM_MAIL_*` values in `.env` (§15).
3. `php artisan down`
4. Merge `saas/phase-5` into `master` on your computer and push. Then cPanel → Git Version Control → Update from Remote → Deploy HEAD Commit. "Last Deployed SHA" must be the new commit.
5. `php artisan optimize:clear`, then `php artisan up`. No migration.
6. **Check:** log in as the owner of Eco Earth BD, open Users and Activity Log (your login is the first line), add a test person, use the link, then switch the person off.

### Rollback

`php artisan down`; in `~/repositories/eco` `git checkout <commit from step 1>`, then Deploy HEAD Commit in cPanel, `php artisan optimize:clear`, `php artisan up`. Later `git checkout master` there again. The database needs nothing: accounts, roles and links made in the meantime keep working, and the new log lines stay readable on the panel. **But the older code does not know items switched off for one person: those people then have everything their role has.** Give them a smaller role or switch them off first.

---

## 18. Phase 6 result (2026-12-29)

Branch `saas/phase-6`, made from `saas/phase-5`; it contains all earlier phases. **No database changes** of its own. Nothing was pushed, merged or deployed.

**To go live, follow [go-live-guide.md](go-live-guide.md).** It replaces the "Production steps" of §12 to §17.

### What was checked

The 544 dashboard addresses go through one permission check (tested in Phases 2 and 5). The other 226 (shop, payments, courier messages, riders, customers, panel) were read one by one. This was found and fixed, each with a test:

| Problem | Now | On the live site until you deploy? |
|---|---|---|
| Anybody could open an order page by its number and see name, phone and address | Needs the customer's own link or account; others go to the tracking page | yes |
| Tracking with only a 5-digit invoice number showed name, phone and address | Shown only when invoice number and phone both match; limit on tries | yes |
| A small bKash payment could mark another order as paid | The payment must belong to that order and be the full amount | yes, if bKash is on |
| The amount to pay came from the browser session (bKash, aamarPay, UddoktaPay) | Comes from the order | yes, if they are on |
| Opening an old payment link of a paid order set it back to "pending" | Paid stays paid | yes, if they are on |
| UddoktaPay's background message always failed | Works, and is confirmed with UddoktaPay's own server | yes, if it is on |
| Steadfast messages were believed from anybody when no token was saved | Without a token the shop asks Steadfast itself | only without a saved token |
| Unfinished orders took product prices from the browser | Prices come from the server's cart | yes |
| No limit on tries: rider login, staff password reset, coupon, complaint, newsletter, unfinished order | Limited | yes |
| Rider photo and payment logo kept any file ending | Pictures only (SVG no longer) | yes |
| Laravel's own old password pages were open | Not found | yes (they only gave an error) |
| All stores shared one picture folder, and one could delete another's file | Own folder per store; only own files can be deleted. Eco Earth BD's addresses stay the same | only with a second store |
| Google/Facebook login used Eco Earth BD's keys in every store | Only in the store that owns the keys | only with a second store |

### The 15 checks of the prompt's §8

| # | Check | Test |
|---|---|---|
| 1 | Store A cannot view, edit, delete, export or download anything of store B, also by a changed number | `StoreSeparationTest`, `MerchantIsolationTest` |
| 2 | Two stores can use the same SKU, coupon code and customer phone | `MerchantIsolationTest` |
| 3 | Staff without `orders.view` cannot open orders | `AccessControlTest` |
| 4 | A permission the store does not have is refused | `StaffScreensTest`, `PlanAccessTest` |
| 5 | Removing a module takes it from the staff on the next request | `AccessControlTest` |
| 6 | An address without a permission is denied, and new addresses are caught | `RouteCoverageTest`, `PublicRoutesTest`, `PanelRoutesTest` |
| 7 | Open at 23:59:59 on the end date, locked at 00:00:00, without cron | `ShopLockTest`, `StoreStatusTest` |
| 8 | Somebody already logged in is blocked when the store expires | `DashboardLockTest` |
| 9 | Works during the grace days, locks after them | `StoreStatusTest` |
| 10 | Early and late renewal; approving twice extends once | `SubscriptionManagerTest`, `PaymentDeskTest` |
| 11 | A payment does not unlock a suspended store | `PaymentDeskTest` |
| 12 | Payment and courier updates are saved while the store is locked | `ShopLockTest` |
| 13 | Staff cannot raise their own access; store accounts cannot open the panel | `StaffScreensTest`, `SystemAccountsTest`, `PanelLoginTest` |
| 14 | A deactivated user is out at once | `AccessControlTest` |
| 15 | Eco Earth BD has the same numbers, order totals and addresses after the move | `StoreSnapshotTest` and the rehearsal below |

For check 1, about 230 dashboard and 30 customer addresses were opened in store A with record numbers of store B. No data of B was shown, and B's database was never asked. 42 of the dashboard addresses answer with an error page instead of "not found" when the number does not exist. That is old code and shows nothing.

### Rehearsal of the move

Done on a copy of the local Eco Earth BD database, set back to today's live structure, with 300 made-up orders added.

- All commands of the guide's section 4 ran without an error. `store:snapshot` said "Nothing is different."
- 42 public pages, old code against new code: same addresses and same answers. The only differences are texts and picture copies changed on purpose.
- Going back (guide, section 7 B): the database was as before, a new order placed in between was kept, and the old code showed the same 42 pages.
- **Not rehearsed:** the real cPanel server, `artisan down`/`up`, and real payments, courier messages and emails. The local copy has 7 products and is not a fresh copy of the live database.

### Tests

Full suite on the last code of this branch:

```
Tests: 637, Assertions: 4965
Failing: 74, the same 74 as before Phase 1. New failures: none
Blade check: 452 views, 0 with errors
```

The 74 old failures come from the older code of the shop. The payment and courier companies are imitated in the tests; no real money or parcel was used.

**No separate reviewer:** I read the whole change again myself, which is weaker than a fresh pair of eyes.

### Hand-check

I walked through the demo store in Chrome: picture upload, cart, checkout, order page, tracking, unfinished order. To check it yourself, start Laragon:

1. `http://demo.saas.localhost`: place an order with cash on delivery. You see the order page; its address ends with a long key.
2. Copy that address into a private window: it opens. Remove everything from the `?` on: you come to the tracking page instead.
3. On the tracking page enter only the invoice number: status, but no full name, phone or address. Enter invoice number and phone: everything is shown.
4. Log in at `http://demo.saas.localhost/login` and upload a picture for a category. The file is in `public/uploads/stores/demo/category`.
5. `http://demo.saas.localhost/customer/login` has no Google button; `http://eco.localhost/customer/login` still has it.
6. `http://demo.saas.localhost/password/reset` shows "not found". `/admin/forgot-password` still works.

### Known limits

- **The automatic Google Drive backup holds only the Eco Earth BD database**, not the platform or other stores (guide, section 6).
- "Bilai Para" is still a link in the footer and a button on the home page of every store.
- A new store shows a broken picture until its logo is uploaded.
- Invoice numbers are random with 5 digits and can repeat.
- Calls to the SMS and courier companies do not check the other side's certificate.
- Staff who may edit pages can put any HTML in them.
- The staff "forgot password" form tells whether an email address exists.

---

## 19. After Phase 6: live-site fix, all backups, "Bilai Para" (2026-12-29)

### Small security update on `master` (commit 2dcb60e, no SaaS code, no database change)

The fixes of §18 that the live site needs now, on the old code: order pages, tracking, bKash, aamarPay, UddoktaPay, Steadfast, unfinished orders, limits on tries, safe file endings and the old password pages.

**Also found and fixed there:** the old mobile app address `/api/v1/mobile/orders/track/<invoice number>` gave everybody the full name, phone and address of a customer. §18 missed it, because the SaaS branches no longer have the app addresses. Now it needs the phone number too, and tries are limited, also for the app login.

```
master before:   Tests: 275, Assertions: 1315, failing: 78
with the update: Tests: 306, Assertions: 1460, failing: the same 78
```

It was also tried in Chrome on a copy of the shop with the live table layout: cart, checkout, order page, tracking.

### Branch `saas/before-second-store` (from `saas/phase-6`, which stays as it is)

This is now the branch to go live with; the guide says so. It contains the update of `master`. No database change.

- **Backups of all databases.** The nightly Google Drive backup saves the platform and every store, also closed ones, each in its own file. If one fails, the others are still saved, the command says which one failed, and the older copies of the failed one are kept.
- **Panel → Overview → Backups** shows a system admin when each database was saved last. "Late" means more than 36 hours ago.
- **The Google Drive page** was closed to everybody once the platform is on, so a lost connection could not be repaired. A system admin can now open it through "Log in as merchant" on Eco Earth BD. System staff and store owners cannot, and the download button stays closed during a visit.
- **"Bilai Para"** is gone from the footer of every store. The home page button was already hidden inside the page's code (§18 called it visible, which was wrong); that is removed too.

```
Tests: 645, Assertions: 5017
Failing: 74, the same 74 as before Phase 1. New failures: none
Blade check: 452 views, 0 with errors
```

In the full run (six parts at the same time) one more test failed: `StoreFilesTest::test_everything_uploaded_in_a_store_lands_in_its_folder`. A banner test in another part had put two pictures in the same upload folder at that moment. That part was run again alone and the test passed.

The backup files of the platform and the demo store were put back into an empty database: every table was the same. The upload itself was imitated; nothing was sent to Google.

### Known limits

- Pictures and `.env` are not in the Google Drive backups.
- Other stores have no "Why Choose" section on their home page, and no screen to write one.

### Added later the same day

- **"Why Choose Eco Earth BD ?"**, with its texts about spices and its two photos, is now only on the home page of Eco Earth BD. The owner agreed.
- The owner pushed and deployed the security update 2dcb60e. Server: PHP 8.2.36, Laravel 12.48.1, `fileinfo` on, `/bin/mysqldump`, cPanel terminal works. Seen from outside: `/customer/order-success/1` goes to tracking, `/password/reset` and `/register` are "not found", `/admin/forgot-password` opens.
- `mamunshaque.com` is on the same server as the shop. `admin.mamunshaque.com` and `ecoearth.mamunshaque.com` do not exist yet.

```
Tests: 646, Assertions: 5039
Failing: 74, the same 74 as before Phase 1. New failures: none
Blade check: 452 views, 0 with errors
```

### 2026-12-30

- **Database connections.** The live server allows 100 connections for all its sites together, and that limit was reached: 252 times "Too many connections" in the shop's log, 16 to 18 December. There is no separate limit for this account. With the platform on, a shop page held two connections until it was finished. Now `LockStore` closes the platform connection as soon as it knows that the store is open. The dashboard opens it again when it needs it.
- **Live site:** the waiting step `add_button_colors_and_footer_logo` has run. The one switched-off staff account (id 34, made on 2026-12-27) is locked; its old details are in `~/locked-accounts.json` on the server.
- **Backups for now** are made by hand in cPanel; the go-live guide says when. Google Drive has to work before the second store.

```
Tests: 648, Assertions: 5045
Failing: 74, the same 74 as before Phase 1. New failures: none
```
