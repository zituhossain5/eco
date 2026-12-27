# SaaS Phase 3: Subscription and Automatic Lock — Implementation Plan

> **For agentic workers:** use superpowers:executing-plans. Steps use checkboxes.

**Goal:** every store has a plan and dated subscription periods; a store that is not started, expired or suspended is locked by the server from the dates alone, and a payment approved by the system admin opens it again.

**Spec:** `docs/saas-roles-subscription-prompt.md` (§3 "How access is decided", §4, §6 plan limits, §7 Phase 3, §8 tests 7–12) and `docs/saas-plan.md` (§7, §10 decision 4).

**Architecture:** `App\Subscriptions\StoreStatus` works out a store's state from its rows and "today in Asia/Dhaka"; nothing is stored or cached. `CurrentStore` reads it once per request. Two gates use it: the global middleware `LockStore` (shop front) and `AccessControl` / `AdminMiddleware` (dashboard). `SubscriptionManager` is the only writer of periods and suspension; `PaymentDesk` is the only writer of payments and calls the manager on approval.

## Constraints

- Platform database only: the six approved tables of §7 minus `activity_logs` (Phase 4, with its screen) plus three columns on `merchants`. No store database change.
- `PLATFORM_ENABLED=false`: no lock, no plan, no limits, no "My Subscription". As before.
- Local and test databases only. No push, no deploy.
- Dates are calendar days in Asia/Dhaka. The end date is the last usable day.

## Decisions

1. **What an expired store's owner sees is a setting per store** (`merchants.expired_access`). The prompt says "only the subscription page"; the owner decided "admins can only view" for Eco Earth BD. New stores: `closed` (prompt). Eco Earth BD: `view_only`. Suspended and not-started stores always get the subscription page only.
2. **View-only = GET pages of `view` permissions, dashboard and reports.** No forms, exports, invoices to print, or settings. Store owner only; staff see "contact your store admin".
3. **Periods are never changed in place.** A correction is a new row with `replaces_id`; the old row stays as history.
4. **Length = count + unit (day/month/year)**, not `length_days`: 1 year must stay 1 year in leap years. A first period of 1 year from 2026-12-27 ends 2027-12-27 (owner's dates); an early renewal ends 1 year after the current end date.
5. **Renewal during grace counts as early**: it continues from the end date, so grace is not free time.
6. **No plan on a period = everything allowed, no limits** (Eco Earth BD).
7. **Stores registered before this phase** get one open-ended period from the migration, so the update itself never locks a store. A store with no period at all is locked.
8. **Courier status checks keep running for locked stores** (delivery statuses must not be lost); the sitemap job and Facebook purchase events pause.
9. **Riders' panel is locked like staff.** Unknown addresses of a locked store give the same 503 page.
10. **Operated by commands until the Phase 4 screens:** `platform:plan`, `merchant:subscription`, `merchant:suspend`, `merchant:payments`.
11. **Payment instructions and support contact come from `.env`** (`PLATFORM_PAY_*`, `PLATFORM_SUPPORT_*`) until Phase 4. No SMS reminders: the platform has no SMS account; the `channel` column is ready.
12. **Plan limits** count active non-owner staff accounts and all products. Checked in the models, so import and the HR form cannot go around them.

## Review focus

- Today's date taken in the server's or UTC time zone instead of Dhaka → off by hours at midnight.
- GET dashboard links that change data, in view-only mode.
- A payment callback or courier webhook refused by the lock.
- Two approvals or an approval and a date change at the same moment.
- A locked store's owner stuck: login, logout, forgot password and the payment form must work.

## Tasks

### Task 1: Tables and models
Files: `database/migrations/platform/2026_12_28_000001_create_subscription_tables.php`, `app/Models/Platform/{Plan,PlanPermission,Subscription,SubscriptionPayment,SubscriptionReminder}.php`, `Merchant.php`, `tests/Concerns/UsesPlatformDatabase.php`, `UsesTwoStores.php`; test `tests/Feature/Subscriptions/SubscriptionTablesTest.php`.
- [ ] Test: existing merchants get one open-ended period; same method + transaction ID refused, same ID with another method allowed, no ID allowed twice; one replacement per row.
- [ ] RED, implement, GREEN, commit.

### Task 2: State from dates
Files: `app/Subscriptions/{StoreState,StoreStatus}.php`; test `StoreStatusTest.php`.
Produces `StoreStatus::of(Merchant, ?CarbonInterface $now = null)` with `state`, `period`, `coveredUntil`, `isLocked()`, `isViewOnly()`, `daysLeft()`, `isExpiringSoon()`.
- [ ] Test: open at 23:59:59 on the end date, locked at 00:00:00, also with the app in UTC; grace; scheduled; suspended wins; no rows = locked; no end date; replaced rows ignored; joined periods count as one end date.
- [ ] RED, implement, GREEN, commit.

### Task 3: Changing periods and suspension
Files: `app/Subscriptions/{SubscriptionManager,Length,SubscriptionProblem}.php`; test `SubscriptionManagerTest.php`.
- [ ] Test: start, early / grace / late renewal, leap year, no overlap, correction keeps the old row and needs a reason, suspend / reactivate do not touch dates.
- [ ] RED, implement, GREEN, commit.

### Task 4: Payments
Files: `app/Subscriptions/PaymentDesk.php`; test `PaymentDeskTest.php`.
- [ ] Test: submit does not unlock; approve unlocks; approve twice extends once; suspended stays locked; used transaction ID refused (other case and spaces too); reject then approve; record = submit + approve.
- [ ] RED, implement, GREEN, commit.

### Task 5: Lock the shop front
Files: `app/Subscriptions/CurrentStore.php`, `app/Http/Middleware/LockStore.php`, `resources/views/store/unavailable.blade.php`, `bootstrap/app.php`, `FacebookCapiService.php`; test `ShopLockTest.php`.
- [ ] Test: every non-dashboard route is 503 except a written list; JSON answer; no word about payment; a Steadfast webhook and an aamarPay return are still saved; store B unaffected; platform off unaffected.
- [ ] RED, implement, GREEN, commit.

### Task 6: Lock the dashboard, view-only, My Subscription
Files: `AccessControl.php`, `PermissionCatalog.php`, `AdminMiddleware.php`, `SubscriptionController.php`, `resources/views/backEnd/subscription/{show,locked-staff}.blade.php`, `resources/views/backEnd/layouts/partials/subscription-banner.blade.php`, `master`, `sidebar`, `routes/web.php`, `config/platform.php`, `.env.example`; test `DashboardLockTest.php`, `MySubscriptionTest.php`.
- [ ] Test: logged-in owner and staff blocked at midnight; owner sent to the subscription page and can submit; JSON 403; view-only owner opens every view page with no write query and no other route; suspended = no view-only; staff never open the page; banner.
- [ ] RED, implement, GREEN, commit.

### Task 7: Plans decide access and limits
Files: `AccessControl.php`, `app/Subscriptions/PlanLimits.php`, `AppServiceProvider.php`, `MerchantAccess.php`; test `PlanAccessTest.php`.
- [ ] Test: plan without coupons blocks owner and staff on the next request and gives it back; single items added and removed; limits on staff, reactivation, products; smaller plan keeps data.
- [ ] RED, implement, GREEN, commit.

### Task 8: Commands, store creation, reminders, schedule
Files: `app/Console/Commands/Platform/{PlatformPlan,MerchantSubscription,SuspendMerchant,MerchantPayments,SendSubscriptionReminders}.php`, `CreateMerchant.php`, `RunForMerchants.php`, `app/Mail/SubscriptionReminderMail.php`, `routes/console.php`; tests `SubscriptionCommandsTest.php`, `RemindersTest.php`, `RunForMerchantsTest.php`, `CreateMerchantTest.php`.
- [ ] Test: each command; a change that locks the store now asks first; reminders 30/15/7/3/1 once each, a missed day is caught up with one mail, none after renewal or while suspended, a failed mail is tried again.
- [ ] RED, implement, GREEN, commit.

### Task 9: Whole check
- [ ] Full suite, no new failures. Migrate the local platform database (backup first). Browser check on the demo store: active, ending soon, expired (closed and view-only), suspended, dark mode, phone width.
- [ ] Fresh review, fix important points with tests, docs §15 (changes, tests, hand-check, production, rollback), commit.
