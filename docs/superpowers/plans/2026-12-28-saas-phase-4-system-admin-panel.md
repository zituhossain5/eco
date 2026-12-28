# SaaS Phase 4: System Admin Panel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The company runs the whole platform from its own panel at `admin.<platform domain>`: stores, plans, dates, payments, menu access, store owners, system staff, activity log and "Log in as merchant".

**Architecture:** One extra host in the same app. `IdentifyMerchant` recognises the panel host and calls `MerchantContext::activatePanel()`: the default database is the *platform* database, with its own session folder and cookie, so a panel page can never read a store by accident. All panel routes live in `routes/platform.php` under `/system` and answer only on that host; every other address on the host is a 404. Pages call the same services as the Phase 3 commands (`SubscriptionManager`, `PaymentDesk`), plus new shared ones for store creation, menu access and plans. Every change writes one row in `activity_logs`.

**Tech Stack:** Laravel 12, Blade and the existing admin theme, MySQL. No new Composer package (the deploy does not upload `vendor`): two-factor codes are the open TOTP standard (RFC 6238) in one small class, tested with the RFC's own numbers.

**Spec:** `docs/saas-roles-subscription-prompt.md` §3, §5, §6, §7 Phase 4 and `docs/saas-plan.md` §7, §10.

## Global Constraints

- The panel works when every store is locked, and while a store's database is broken.
- `PLATFORM_ENABLED=false`: no panel, nothing changes for the live site.
- A panel route that is not in the permission list is refused; a test lists all routes.
- Passwords are never shown or emailed. Only one-time links that expire.
- Activity log: no edit or delete in the app, never a password, token or key.
- Match the dashboard: same theme, dark mode, phone width.

## Decisions

1. **Address:** `admin.<PLATFORM_DOMAIN>` → `/system`. The prefix keeps panel and store routes apart in one app.
2. **Two-factor is required** for every system account: set up at the first login (QR or key), 8 one-time recovery codes. A code works once.
3. **System staff** have a tick list, with two ready-made sets (Support, Billing) to start from. No separate role table.
4. **One `invitations` table in the platform database** for system accounts and store owners, instead of one table in every store database (§7): no change to store tables.
5. **`support_logins`** replaces the planned `impersonation_tokens`: the one-time token (2 minutes) and the record of the visit (60 minutes, reason, who) in one row.
6. **Log in as merchant** opens the dashboard as the store owner, also when the store is locked, and with the lock lifted for this visit only (support must be able to help). Blocked: every password change and the pages that hold keys (email, payment, SMS, courier, Facebook and fraud API settings). Every save is logged with the support person's name.
7. **`platform_settings`** (new small table): where to pay and the support contact get a screen; `.env` stays the fallback.
8. **Creating a store** needs an empty database made in cPanel first; the panel cannot create databases there. Registering an old store's existing database stays a command.
9. **The invitation link is shown to system admins to copy** as well as emailed. System staff only get "email sent", so a staff member cannot take over a store with the link.
10. **A new password ends all other logins** of that account, for system and store accounts, "remember me" included.
11. Income = approved payments, by approval date in Asia/Dhaka.

## Review Focus

- A store account, or a system account without the second step, opening any panel page.
- Panel pages answering on a store host, or store pages on the panel host.
- The support token used twice, late, on another store, or after the person was deactivated.
- Store creation failing half-way (bad database, taken domain, mail server down).
- The last active owner of a store, and the last active system admin.

## Tasks

### Task 1: Host, tables, shell

**Files:** Create `database/migrations/platform/2026_12_28_000002_create_panel_tables.php`, `routes/platform.php`, `app/Http/Middleware/PanelHost.php`, `resources/views/platform/layouts/*`. Modify `MerchantContext`, `IdentifyMerchant`, `bootstrap/app.php`, `AppServiceProvider`. Test `tests/Feature/Panel/PanelHostTest.php`.

**Produces:** `MerchantContext::activatePanel(Request)`, `isPanel(): bool`; `Platform::panelHost(): ?string`, `Platform::url(string $host, string $path): string`.

- [x] Tests: `/` on the panel host goes to `/system/login`; store addresses give 404 there; `/system/*` gives 404 on a store host and with the platform off; panel requests use the platform database and their own cookie.
- [x] Implement, run, commit.

### Task 2: Login with two-factor

**Files:** Create `app/Support/Totp.php`, `app/Http/Middleware/PanelAccess.php`, `app/Http/Controllers/Platform/{Login,TwoFactor,Account,Invitation}Controller.php`, `app/Platform/Invitations.php`, `app/Console/Commands/Platform/PlatformUserLink.php`. Modify `PlatformUser`, `SystemPermissions` (route list). Test `PanelLoginTest`, `TotpTest`, `PanelRoutesTest`, `InvitationTest`.

**Produces:** `Totp::secret()`, `Totp::code($secret, $step)`, `Totp::verify($secret, $code, $lastStep): ?int`; `Invitations::forSystemUser(PlatformUser, ?by): string`, `forStoreUser(Merchant, int $userId, string $email, ?by): string`, `find($token)`, `accept(Invitation, $password)`.

- [x] Tests: RFC numbers; password alone opens nothing; first login sets up two-factor; used code, wrong code, too many tries; recovery code once; deactivated or new password ends the session; every route listed; store owner refused; link works once and expires.
- [x] Implement, run, commit.

### Task 3: Activity log

**Files:** Create `app/Models/Platform/ActivityLog.php`, `app/Platform/Activity.php`. Modify `SubscriptionManager`, `PaymentDesk`, `MerchantAccess`, `PlatformPlan`. Test `ActivityLogTest`.

**Produces:** `Activity::record(string $action, ?Merchant $merchant = null, ?string $subject = null, array $old = [], array $new = []): void`.

- [x] Tests: who, store, old and new values, IP; secrets stripped; rows cannot be changed or deleted; a failed change leaves no row.
- [x] Implement, run, commit.

### Task 4: Stores

**Files:** Create `app/Platform/StoreCreator.php`, `app/Platform/StoreInspector.php` (staff and usage, read from the store database), `app/Access/StoreAccess.php`, `app/Http/Controllers/Platform/{Store,StoreStaff,StoreAccess,StoreSubscription}Controller.php` and views. Modify `CreateMerchant` (uses `StoreCreator`), `StoreStatus::ofAll(Collection): array`. Test `StoresTest`, `CreateStoreTest`, `StoreStaffTest`.

- [x] Tests: list, search, state filter; create makes store, owner, plan, dates and link, and a failure leaves nothing; domains; dates, suspend, menu access; staff list, link, role, deactivate, never without an active owner; a broken store database still shows the page.
- [x] Implement, run, commit.

### Task 5: Plans, payments, overview, settings, system staff, log screen

**Files:** Controllers `Plan`, `Payment`, `Overview`, `Settings`, `Staff`, `Activity` in `app/Http/Controllers/Platform`, views, `app/Platform/PlatformSettings.php`, `app/Access/PlanEditor.php`. Test `PlansTest`, `PanelPaymentsTest`, `OverviewTest`, `SystemStaffTest`.

- [x] Tests: plan saved with limits and tick list; approve once, reject with note, record; counts and income; staff see only what they were given; the last system admin stays; settings reach My Subscription.
- [x] Implement, run, commit.

### Task 6: Log in as merchant

**Files:** Create `app/Platform/SupportSession.php`, `app/Models/Platform/SupportLogin.php`, `app/Http/Controllers/Admin/SupportLoginController.php`, banner partial. Modify `AdminMiddleware`, `AccessControl`, `LockStore`, `master`. Test `SupportLoginTest`.

- [x] Tests: needs a reason and the permission; token once, 2 minutes, right store; works on a locked store; passwords and key pages refused; saves are logged; ends after 60 minutes, on leaving, or when the system account is switched off.
- [x] Implement, run, commit.

### Task 7: Check and hand over

- [x] Full suite with no new failures, Blade lint, browser check with dark mode and phone width, one fresh review, fixes with tests, `docs/saas-plan.md` §16 with production steps and rollback, commit.
