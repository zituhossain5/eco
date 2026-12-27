# Phase 1b: remove vendor, reseller, mobile app and the hidden login — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The vendor marketplace, the reseller programme, the mobile app API and the hidden `/super/7575` login are gone from the code. The shop, admin, checkout, payments, courier webhooks and rider panel keep working.

**Architecture:** Delete the feature folders, routes, middleware and views. Then remove every branch in shared code that sends people to those features, pays vendors or resellers, or logs them in. Tables, columns and data stay; no migration in this phase. Accounts that still carry a vendor or reseller role are refused at the admin gate instead of being sent to a panel that no longer exists.

**Tech Stack:** Laravel 12, PHP 8.3, PHPUnit 11, spatie/laravel-permission 6.

**Spec:** `docs/saas-plan.md` §10 decision 3 ("Their code, routes, menus and screens are removed. Their tables and data stay until decided separately"), §10 decision 4 (remove `/super/7575`, confirmed 2026-12-27), §12 known limits (cat-shop home text, proposed for 1b).

## Global Constraints

- No schema change, no migration, no data change. Columns such as `products.vendor_id`, `products.reseller_price`, `orders.reseller_profit`, `orders.customer_payable_amount` and every vendor/reseller table stay.
- Courier webhooks (`/api/redx/webhook`, `/api/steadfast/webhook`, `/api/pathao/webhook` in `routes/web.php`) and payment callbacks (bKash, AamarPay, UddoktaPay, ShurjoPay) keep working. Note: §10 says these are in `routes/api.php`; they are in `routes/web.php`. All of `routes/api.php` is the mobile app.
- Laravel's published views under `resources/views/vendor/mail`, `vendor/notifications`, `vendor/pagination` are not the vendor panel and stay.
- Keep `laravel/sanctum` in composer (the server's `vendor/` folder is uploaded by hand); remove only its use.
- Work on branch `saas/phase-1b` (from `saas/phase-1`). Never on master, never push, never deploy.
- Keep existing coding style. Do not touch unrelated files.

## Review Focus

1. An account on the live database that still has a vendor or reseller role (Spatie role or `users.role` column) must not get into the admin panel once the vendor/reseller panels are gone. Today `AdminMiddleware` lets in anyone with any role and only stops these two.
2. A payment callback for an old order whose `reseller_profit` is set must not crash on a missing route; it goes to the normal customer order-success page.
3. A courier "delivered" or "cancelled" webhook must not call removed vendor/reseller settlement code.
4. Old orders that were reseller orders still show the right total on admin invoice, print and process pages (`customer_payable_amount`) — that is order data, not a reseller feature.
5. Customer login with a phone or email that belongs to an old vendor row must not log anyone into the admin guard.

---

### Task 1: Mobile app API and hidden super login

**Files:**
- Delete: `routes/api.php`, `app/Http/Controllers/Api/` (FrontendController, Mobile/*), `user.apk`, `app/Http/Controllers/Admin/SuperLoginController.php`, `resources/views/backEnd/auth/super-login.blade.php`
- Modify: `bootstrap/app.php` (drop `api:` routing), `routes/web.php` (drop `/super/7575` and `/super/7575/clear` routes and the `use`), `app/Models/Customer.php`, `app/Models/User.php` (drop `HasApiTokens`)
- Test: `tests/Feature/RemovedFeaturesTest.php`

- [ ] Step 1: Write tests `test_mobile_app_api_is_gone` (GET `/api/v1/app-config`, `/api/v1/mobile/products`, POST `/api/v1/mobile/auth/login` → 404), `test_hidden_super_login_is_gone` (GET `/super/7575` → 404; route names `super.login`, `super.clear` not registered), `test_courier_webhooks_and_admin_cache_clear_stay` (route names `redx.webhook`, `steadfast.webhook`, `pathao.webhook`, `admin.clear.cache` registered).
- [ ] Step 2: Run `php artisan test --filter=RemovedFeaturesTest`. Expected: the two "gone" tests FAIL (200/route exists), the "stay" test PASSES.
- [ ] Step 3: Delete and modify the files above.
- [ ] Step 4: Run the filter again. Expected: PASS. `php artisan route:list` runs without error.
- [ ] Step 5: Commit.

### Task 2: Vendor and reseller panels, landing pages and admin screens

**Files:**
- Delete: `app/Http/Controllers/Vendor/`, `app/Http/Controllers/Reseller/`, `app/Http/Controllers/Admin/{Vendor,VendorVerification,VendorWithdrawal,Reseller,ResellerDeposit,ResellerOrder,ResellerVerification,ResellerWithdrawal}Controller.php`, `app/Http/Middleware/{VendorMiddleware,ResellerMiddleware,ResellerCustomDomain,DisableLegacyCommerceFeatures}.php`, `app/Helpers/ResellerOrderHelper.php`, `app/Console/Commands/InitializeVendorWallets.php`, `app/Models/{Vendor,VendorWallet,VendorWalletTransaction,VendorWithdrawal,ResellerDeposit,ResellerLandingContactMessage,ResellerLandingNewsletterSubscriber,ResellerLandingPage,ResellerLandingProduct,ResellerWalletTransaction,ResellerWithdrawal}.php`, `config/business.php`, views `resources/views/vendor/{analytics,customers,dashboard,orders,products,settings}.blade.php`, `resources/views/vendor/{layouts,partials,products,refunds,verification,withdrawals}/`, `resources/views/reseller/`, `resources/views/backEnd/{vendor,reseller,reseller_orders}/`, `resources/views/frontEnd/layouts/pages/{vendor-shop,sellers}.blade.php`
- Modify: `routes/web.php` (vendor, reseller, `/r/{slug}`, admin vendor/reseller, `shop/{slug}`, sellers routes), `bootstrap/app.php` (middleware aliases, global `ResellerCustomDomain`, `DisableLegacyCommerceFeatures`), `app/helpers.php` (drop `reseller_landing_url`)
- Test: `tests/Feature/RemovedFeaturesTest.php`, `tests/Feature/AccountingIntegrityTest.php`, `tests/Feature/AdminSidebarTest.php`

- [ ] Step 1: Add `test_vendor_and_reseller_pages_are_gone_even_when_switched_on` (with `config(['business.vendor_enabled' => true, 'business.reseller_enabled' => true])`: `/vendor/dashboard`, `/reseller/dashboard`, `/r/any-slug`, `/shop/any-slug`, `/sellers`, `/admin/vendors`, `/admin/resellers`, `/admin/reseller-orders` → 404 or redirect-to-login, never a vendor/reseller page; route names starting `vendor.`, `reseller.`, `admin.vendor`, `admin.reseller` not registered) and `test_no_code_points_at_removed_features` (scan `app/`, `routes/`, `bootstrap/app.php`, `resources/views/` except `resources/views/vendor/{mail,notifications,pagination}`: no `route('vendor.`, `route('reseller.`, `route('admin.vendor`, `route('admin.reseller`, `Models\Vendor`, `Models\Reseller`, `ResellerOrderHelper`, `reseller_landing_url`, `business.vendor_enabled`, `business.reseller_enabled`).
- [ ] Step 2: Run the filter. Expected: both FAIL.
- [ ] Step 3: Delete and modify the files above. Update `AccountingIntegrityTest::test_legacy_vendor_and_reseller_public_routes_are_disabled` and `AdminSidebarTest` (drop `admin.reseller-orders.index`) to match.
- [ ] Step 4: The scan test still fails on shared code — that is Task 3. The 404 test PASSES.
- [ ] Step 5: Commit.

### Task 3: Shared code no longer reaches vendor or reseller features

**Files (modify):**
- Payments: `Frontend/{BkashController,AamarPayController,UddoktaPayController}.php` — success/fail redirects always `customer.order_success`/existing customer routes; UddoktaPay reseller-deposit checkout and verify removed. Amount logic that reads `customer_payable_amount` for old orders stays.
- Courier/settlement: `app/Services/CourierWebhookOrderService.php` (drop vendor earnings, reseller wallet credit, reseller delivery-charge deduction), `DeliveryBoy/OrderController.php` (drop reseller deduction call).
- Login and customer area: `Frontend/CustomerController.php` (signin: customer phone/email only, plus the existing admin-guard path for staff that is not vendor/reseller; register: vendor/reseller registration branches removed — customer registration unchanged; checkout: reseller redirect removed), `Frontend/CustomerPasswordResetController.php` (vendor/reseller phone reset removed), `Auth/LoginController.php`, `Auth/AuthenticatedSessionController.php` (no redirects to removed dashboards; vendor/reseller accounts are refused), `Middleware/AdminMiddleware.php` (vendor/reseller roles refused with logout + redirect to login), `Middleware/DemoModeMiddleware.php`.
- Storefront: `Frontend/FrontendController.php` (home vendor-shop cards, `vendorShop`, `sellers` removed), `frontEnd/layouts/master.blade.php` (Vendor Panel / Reseller Panel / become-a-seller links), `frontEnd/layouts/pages/index.blade.php` (vendor shops section).
- Admin products, orders, refunds: `Admin/ProductController.php` (vendor eager loads; `reseller_price` validation kept only if the form field stays — form field removed, column stays), `Admin/InhouseProductController.php`, `Admin/WholesaleProductController.php` (vendor dropdown/column removed), `Admin/OrderController.php` (`orderdetails.vendor`, `vendor_id` on new lines), `Frontend/RefundController.php` (`vendor_id`), `Admin/GeneralSettingController.php` (vendor/reseller enable flags), `Admin/UserController.php`, `Admin/EmployeeController.php` (keep excluding vendor/reseller-role accounts), backEnd views `layouts/partials/sidebar`, `product/{index,pending,show,wholesale,create,edit}`, `order/partials/order_quick_view_body`.
- Models: `Product`, `OrderDetails`, `Refund`, `User`, `WholesaleProduct` (drop `vendor()` relations and `scopeByVendor`; fillable column names stay).
- Seeders: `database/seeders/RoleSeeder.php` (no vendor/reseller roles), permission seeder entries for vendor/reseller screens.
- Test: `tests/Feature/RemovedFeaturesTest.php`

- [ ] Step 1: Add `test_vendor_or_reseller_account_cannot_open_admin` (a `users` row with `role` = `reseller`, and one with Spatie role `vendor`; GET `/admin/dashboard` → redirect to `login`, guard logged out), `test_payment_success_for_old_reseller_order_goes_to_customer_page` (unit-level: the redirect helper / route for an order with `reseller_profit` = 50 resolves to `customer.order_success`), `test_courier_delivered_webhook_runs_without_vendor_or_reseller_code` (existing courier service delivered path on an order with `reseller_profit` set: status changes, no exception).
- [ ] Step 2: Run the filter. Expected: the admin and scan tests FAIL; record what the others do.
- [ ] Step 3: Make the modifications above.
- [ ] Step 4: Run the filter → PASS; `php artisan view:cache` compiles every template; `php -l` on every changed PHP file.
- [ ] Step 5: Commit.

### Task 4: Shop default text, hand-check notes, docs

**Files:**
- Modify: `resources/views/frontEnd/layouts/pages/index.blade.php` (default title/description without cat-shop words), `resources/views/frontEnd/layouts/pages/brands.blade.php` (same), `docs/saas-plan.md` (status table, §10 note on webhooks location, new §13 "Phase 1b result" with production steps and rollback)
- Test: `tests/Feature/RemovedFeaturesTest.php`

- [ ] Step 1: Add `test_home_page_default_title_has_no_cat_shop_text` (no SEO title set: home page HTML does not contain "Cat Food"; contains the site name).
- [ ] Step 2: Run → FAIL.
- [ ] Step 3: Change the defaults to neutral text built from the site name.
- [ ] Step 4: Run → PASS. Full suite: no failure that is not in the Phase 1 baseline. Hand-check through Laragon: home, product page, cart, checkout page, admin dashboard, admin products, an order page, `/vendor/dashboard`, `/reseller/dashboard`, `/super/7575`, `/api/v1/app-config` → 404.
- [ ] Step 5: Commit.
