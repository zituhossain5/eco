# SaaS Phase 2: Roles and Permissions — Implementation Plan

**Goal:** every dashboard page, form, export and download is checked on the server against one central permission list, limited first by what the system admin allows the store and then by the staff member's role.

**Spec:** `docs/saas-roles-subscription-prompt.md` (§1, §3, §7 Phase 2, §8 tests 3, 4, 5, 6, 13, 14) and `docs/saas-plan.md` (§3, §7, §10).

**Architecture:** `App\Access\PermissionCatalog` is the only list of permissions and of which route needs which. `AdminMiddleware`, which every dashboard route already uses, looks the route up and refuses it when it has no entry. One `Gate::before` answers every `can()`, `@can` and `permission:` check in the order: account active → store allowed → owner or role. Spatie's tables keep the roles.

## Constraints

- Store databases: no table or column changes. Only rows are added (new permission names, converted role permissions, ready-made roles).
- Platform database: two tables from §7, `merchant_permission_overrides` and `platform_users`.
- Local and test databases only. No push, no deploy.
- With `PLATFORM_ENABLED=false` the store owner keeps everything, including server tools.

## Decisions

1. **Store owner = the "Admin" role** (user #1 already has it), so §7's `is_store_owner` column is not needed. User #1 keeps full access even without the role, as today.
2. **Old permission rows stay in the database, unused.** Going back to the old code then needs no database step. (§9.6 said drop them; that can happen after go-live.)
3. **Super Viser and Salesman keep their names**; their permissions are converted. Five ready-made roles are added beside them.
4. **Orphan vendor/reseller role rows are hidden and cannot be assigned**, not deleted.
5. **No plans yet.** Every store item is allowed unless an override removes it. In Phase 3 the plan's list replaces "allowed by default".
6. **System accounts** get a table, a login guard and a permission check now. Their login page, two-factor step and screens are Phase 4.
7. **Server tools** (Cron Job, Error Log, Backup, whole-server cache clear, permission editor) are never available to a store account while the platform is on.

## Review Focus

1. A route added later without a permission must be refused, and a test must name it.
2. A page that calls helper URLs (order form, courier, dashboard widgets) must still work for staff who may open that page.
3. A permission taken from the store must win over the Admin role and over saved role rows, and saving a role meanwhile must not wipe the hidden rows.
4. A staff member with `staff.edit` or `roles.edit` must not reach more than they have, directly or by editing a role they hold.
5. A user set to inactive while logged in must lose access on the next click.

## Tasks

- [ ] 1. Catalog and gate: `PermissionCatalog`, `AccessControl`, platform override table; unit and gate tests.
- [ ] 2. Server check in `AdminMiddleware`, "no access" page, route-coverage test; old `permission:` lines removed from controllers.
- [ ] 3. Finer checks inside pages: price, revenue, customer phone, order status and payment, owner-only money edits.
- [ ] 4. Data step: convert old names, add ready-made roles, new-store starter data.
- [ ] 5. Sidebar, dashboard and buttons read the new names; permission editor removed.
- [ ] 6. Role and user screens: only grantable items, server refusal, owner protection.
- [ ] 7. System accounts: `platform_users`, guard, create command.
- [ ] 8. Full suite, hand-check, docs with production and rollback steps.
