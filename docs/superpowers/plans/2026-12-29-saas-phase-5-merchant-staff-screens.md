# SaaS Phase 5: Merchant Staff Screens Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A store owner runs their own team: invites staff with a link, resets access, sees who did what, and sees how much of the plan is used.

**Architecture:** The staff, role and subscription pages exist since Phases 2 and 3. This phase adds one-time links (`App\Platform\Invitations`, Phase 4) to them, writes their changes to the platform's `activity_logs`, and adds one page that shows a store its own lines. No table changes.

**Tech Stack:** Laravel 12, Blade and the existing admin theme, MySQL. No new package.

**Spec:** `docs/saas-roles-subscription-prompt.md` §3, §5 "Merchant dashboard", §6, §7 Phase 5; owner's answers of 2026-12-29.

## Global Constraints

- `PLATFORM_ENABLED=false`: there is no platform database, so staff are still made with a password and nothing is logged.
- Passwords are never typed for somebody else, shown or emailed while the platform is on.
- A store sees only its own log lines, and nobody can change them.
- Nobody gives more than they have, changes themselves, or touches an owner unless they are one (StaffRules, unchanged).
- Match the dashboard: same theme, dark mode, phone width.

## Decisions

1. **Dates by system staff (owner, 2026-12-29):** only the plan's normal length. Free trial, no end date, another length or date: system admins only. Counts for creating a store, adding a period, approving a payment and changing dates (never longer than the plan's normal length, no more extra days than there are).
2. **A new password keeps logging the account out elsewhere** (owner, 2026-12-29). Nothing changes.
3. **The link is emailed; only the store owner also sees it to copy.** Other staff with "Add staff" hear whether the email went out.
4. **Staff are switched off, never deleted** (prompt §6). The Delete button, its route and permission go away.
5. **Activity log page: for the store owner, always.** Not a permission, so no plan can remove it and no role gets it. Also in a "view only" store, not in a closed one.
6. **What a store sees of the company:** "Platform team" instead of a name and IP address, and no internal reasons for dates or suspension.
7. **A system admin may change roles and personal permissions in "Log in as merchant"** (prompt §3: view and override any role). System staff may not. Names, emails and passwords stay closed.
8. **Two-step login for stores** (prompt §6, optional): not for now (owner, 2026-12-29).
9. **The list of one person shows what they can really do** (bug found by the owner, 2026-12-29). What is unticked is closed for that person, also when the role has it. Kept as a personal permission row `off:<name>`; test `tests/Feature/Staff/PersonalAccessTest.php`.

## Review Focus

- A store account seeing another store's lines, or the name of a company person through the search field.
- Staff making a link for somebody with more access, or for the owner.
- System staff getting a longer period by another way (correcting dates, extra days, approving a payment).
- The support visit changing its own account's email, or making a password link.
- Everything above with the platform switched off.

## Tasks

### Task 1: Dates by system staff

**Files:** Modify `ReadsPeriodForm`, `StoreController`, `StoreSubscriptionController`, `PaymentController`, views `period-fields`, `stores/subscription`, `payments/show`. Test `tests/Feature/Panel/StaffDatesTest.php`, `CreateStoreTest`.

- [x] Tests: staff with every right get an error for trial, never, length, date when creating, adding, approving; correcting may shorten, not lengthen past the normal length, not empty the end, not raise extra days; the forms do not offer it; a system admin can do all of it.
- [x] Implement, run, commit.

### Task 2: Store log lines and the log page

**Files:** Create `app/Access/StaffLog.php`, `app/Http/Controllers/Admin/ActivityLogController.php`, `resources/views/backEnd/activity_log/index.blade.php`. Modify `Activity`, `PermissionCatalog` (`OWNER_PAGES`), `AccessControl`, `RoleController`, `UserController`, `LoginController`, `ResetPasswordController`, `DashboardController`, sidebar, `routes/web.php`. Test `tests/Feature/Staff/StoreActivityLogTest.php`.

**Produces:** `Activity::inStore(string $action, ?string $subject, array $old = [], array $new = []): void`; `StaffLog::created(User): void`, `StaffLog::change(User|Role $holder, Closure $change): mixed`.

- [x] Tests: logins (right, wrong, switched off), role made, changed, deleted, staff made and changed, password changed: who, before and after; no passwords; the page shows only this store, hides company names and reasons, filters; owner only; nothing written with the platform off.
- [x] Implement, run, commit.

### Task 3: Invite and reset access

**Files:** Create `app/Platform/StaffInvites.php`, `resources/views/backEnd/users/link.blade.php`. Modify `UserController`, `EmployeeController`, `users/*` views, `PermissionCatalog`, `SupportSession`, `routes/web.php`. Test `tests/Feature/Staff/InviteStaffTest.php`, `StaffScreensTest`.

**Produces:** `StaffInvites::enabled(): bool`, `StaffInvites::send(User $user, User $by): array{sent: bool, link: ?string}`; route `users.link`.

- [x] Tests: new person gets a link and no password; the person chooses one and logs in; owner sees the link, other staff do not; a password for somebody else is refused; reset access follows StaffRules; the plan's staff limit; HR form sends a link too; no delete route; platform off keeps the password form.
- [x] Implement, run, commit.

### Task 4: Usage, and roles during a support visit

**Files:** Modify `PlanLimits` (`usage()`), `SubscriptionController`, `subscription/show`, `users/index`, `SupportSession`, `UserController`. Test `MySubscriptionTest`, `SupportLoginTest`.

- [x] Tests: "3 of 5"; a system admin's visit changes a role and a person's permissions, never name, email or password, nor the owner's own account; system staff cannot.
- [x] Implement, run, commit.

### Task 5: Check and hand over

- [x] Full suite with no new failures, Blade lint, browser check with dark mode and phone width, one fresh review, fixes with tests, `docs/saas-plan.md` §17 with production steps and rollback, commit.
