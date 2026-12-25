# Task: turn my ecommerce site into a multi-merchant SaaS with roles, menu permissions and yearly subscriptions

You are working in my existing codebase: an ecommerce storefront plus an admin dashboard, currently running for one store, Eco Earth BD. I want to provide this same storefront and dashboard to many merchants. My company is the system admin and controls everything.

Build on the framework, database, login system, UI components and code style already in this project. Do not rewrite the app or change the stack.

## How to work

1. Start with Phase 0 only. It is read-only: do not change any file until I approve your plan.
2. After that, do one phase at a time. At the end of each phase, run the tests, tell me what changed and how I can check it by hand, then stop and wait for my go-ahead.
3. Work on a new git branch and commit at the end of each phase.
4. Never run migrations, seeders or destructive commands against the live database, and never deploy. Work on a local or staging copy. Give me the production steps, including a backup and a rollback, in writing.
5. If the code conflicts with something in this document, tell me and recommend an option. Do not guess silently.

## My settings (I can edit these)

| Setting | Value |
|---|---|
| Timezone for all subscription dates | Asia/Dhaka |
| Currency | BDT (৳) |
| Default subscription length | 1 year, but system admin can choose any start and end date |
| Grace period after the end date | 0 days (lock immediately); can be changed per merchant |
| Renewal reminders | 30, 15, 7, 3 and 1 days before the end date |
| Merchant payment | Manual at first: bKash, Nagad, bank or cash, confirmed by system admin |
| Merchant web address | A subdomain of our platform domain, with an optional custom domain |
| Merchant sign-up | Only system admin creates merchants; no public sign-up |

## 1. Who uses the system

| Role | Scope | Can do |
|---|---|---|
| System admin | Whole platform | Everything: merchants, plans, menu access, subscriptions, payments, locks, and any merchant's staff |
| System staff | Whole platform, limited | Only the platform permissions system admin gives them, for example support or billing |
| Merchant admin | Own store only | Uses the menu items system admin allowed, and creates staff and staff roles for the store |
| Merchant staff | Own store only | Only the menu items and actions the merchant admin gave them |

Storefront customers are not part of this role system. Their accounts belong to one store and must never open any dashboard.

The system admin panel must be separate from the merchant dashboard, with its own route area and access check. A merchant account must never be able to become a system account through any form or API field.

## 2. Keep each merchant's data separate

This matters most. One merchant must never see or change another merchant's data.

- Preferred design: one application and one database, with a `merchant_id` on every store-owned table. If Phase 0 shows that a different design fits this codebase better, explain why and let me choose.
- Find the current merchant on the server, from the domain for the storefront and from the logged-in user for the dashboard. Never trust a `merchant_id` sent by the browser.
- Apply the merchant filter centrally, so a developer cannot forget it on one query. Check raw SQL, reports, joins, exports, search and bulk actions separately, because they often bypass central filters.
- Opening another merchant's record by changing an ID in the URL must return 404.
- Make unique rules per merchant: product slug, SKU, coupon code, order number, and customer phone or email.
- Separate these per merchant too: uploaded files, cache keys, sessions, queued jobs, scheduled jobs, notifications, sitemap, and SEO data.
- Each merchant has their own logo, name, colours, contact details, email sender, SMS account, courier accounts, fraud API, pixels and payment credentials. Encrypt secrets and show them masked. Never fall back to Eco Earth BD's credentials for another merchant.
- Find and replace every hardcoded "Eco Earth BD" name, logo, domain, phone number and credential.
- Move all existing data to Eco Earth BD as the first merchant, without losing anything or changing its public URLs.

## 3. Menu and action permissions

### Permission list

Create one central list of modules and actions. The sidebar, routes, API checks and permission screens must all read from it. Name permissions as `module.action`, for example `orders.view`.

Actions, where they make sense: view, create, edit, delete, export, plus special ones such as `orders.change_status`, `orders.refund`, `products.edit_price`, `reports.view_revenue` and `customers.view_phone`.

Build the list from the real sidebar and routes in the code. The menus I know of are below, but **this list is incomplete**, so find the rest yourself:

- Team & Access: Users, CRM / HR
- Settings: Site Settings, SEO Settings, Sitemap Settings, Email Settings, Tracking & Pixels, API Integration, Fraud API Settings, Order Restriction, Order Status, IP Block, Delivery Locations, Cron Job, Clear Cache
- Dashboard quick actions: Add Manual Order, Add Product, View All Orders, View Products, Inventory, New Purchase
- Dashboard cards: SMS balance, courier plan, courier dashboard, traffic source, orders, revenue, delivery charge, low stock

Include submenus, and dashboard cards and quick actions. Someone without revenue access must not see revenue on the dashboard home page.

Cron Job and any server-wide tool are for system admin only and can never be given to a merchant. If merchants need Clear Cache, it must clear only their own store's cache.

### How access is decided

A user can do something only if **all** of these are true:

1. Their account is active.
2. The merchant is not suspended and the subscription is valid.
3. System admin has allowed that module and action for the merchant.
4. For staff: their role, or a personal permission, allows it.

Rules:

- System admin sets a merchant's access with a plan, for example Basic, Standard or Premium, and can add or remove single items for one merchant.
- Merchant admin can only give staff what the merchant already has. Items not in the merchant's access must not appear in their staff permission screen, and the server must reject them too.
- If system admin removes an item from a merchant, all that merchant's staff lose it on their next request. If it is given back, the earlier staff settings work again.
- Staff cannot change their own permissions, give others more than they have, or edit the merchant admin.
- Only system admin can transfer or remove the last merchant admin of a store.
- Give merchants ready-made staff roles they can edit: Manager, Order Processor, Inventory Staff, Marketing, Accountant.
- System admin can view and override any role or staff permission in any store.

### Where it is enforced

Hiding a menu item is not security. Check every permission on the server, for every page, form, API endpoint, export, file download and bulk action. A dashboard route with no permission assigned must be denied by default. In the interface, hide what the user cannot open, hide empty menu groups, and show a clear "You do not have access" page on direct visits.

## 4. Subscription and automatic lock

- Each merchant has a subscription with plan, start date, end date, price, grace days and full history. Do not overwrite old periods.
- The end date is the last usable day. With no grace period, access stops at 00:00 Asia/Dhaka the next day.
- **Work out the lock from the dates on every request.** Do not depend on a cron job to lock a store: if cron fails, the store must still lock on time. Use scheduled jobs only for reminders and reports.
- States: Scheduled (start date not reached), Active, Grace, Expired (locked), Suspended (locked by hand by system admin). "Expiring soon" is only a label on Active.
- Suspension is separate from expiry. Recording a payment must not lift a manual suspension.

When a store is Scheduled, Expired or Suspended:

| Area | What happens |
|---|---|
| Storefront | Shows a neutral "This store is temporarily unavailable" page with HTTP 503. No browsing, cart, checkout or storefront API. Do not mention unpaid fees to customers. |
| Merchant admin | Can log in, but sees only the status, amount due, payment instructions, payment history and support contact |
| Merchant staff | Sees a message to contact their store admin |
| Dashboard API and exports | Blocked on the server, including for users already logged in |
| Incoming payment and courier updates | Still verified, accepted and saved for existing orders, so no customer payment or delivery status is lost |
| Marketing and other outgoing automated jobs | Paused |
| Data | Never deleted because of a lock |

Renewal:

- Merchant admin can submit a payment method, amount and transaction ID. This does not unlock the store.
- System admin approves or rejects it, or records a payment directly. Approval extends the subscription and unlocks the store immediately, unless it is suspended.
- If renewed before expiry, the new period starts after the current end date, so no days are lost. If renewed after expiry, it starts on the approval date. System admin can change the dates.
- Approving the same payment twice must not extend twice. Reject a transaction ID already used with the same payment method.
- System admin can also extend, shorten, give a free trial, or give access with no end date, always with a reason.
- Send reminders by dashboard banner and email, and by SMS if the platform has its own SMS account. Send each reminder only once.
- Keep payment recording separate from the unlock logic, so an online payment gateway can be added later. Do not build the gateway now.

## 5. Screens

**System admin panel**
- Overview: active, expiring soon, expired and suspended merchants, plus subscription income
- Merchants: list with search and filters, create, edit, suspend and reactivate
- Merchant details: profile, domain, subscription dates, menu access checklist, staff, payments, usage, activity
- Plans: name, price, length, included modules, and limits for staff and products
- Payments: waiting for approval, approved, rejected
- System staff and their roles
- Activity log

**Merchant dashboard**
- Staff: invite, edit, deactivate, assign role, reset access
- Roles: permission checklist grouped by menu, with "select all" per group
- My Subscription: plan, dates, days left, payments, renew
- Store activity log
- A banner when the subscription is ending soon

Match the current dashboard design, including dark mode, mobile layout, and any existing Bangla and English text.

## 6. Security and account rules

- Creating a merchant is one complete operation: store, admin account, plan, dates and default settings. If one part fails, none is saved.
- Invite users with a one-time link that expires, so they set their own password. Never email or display passwords.
- Require two-factor login for system accounts. Make it optional for merchants.
- Limit repeated login attempts.
- Deactivating a user, or changing their password, ends all their sessions immediately. Deactivate staff instead of deleting them, so order history keeps their name.
- System admin can "Log in as merchant" for support. Show a clear banner, require a reason, log it, and block changing passwords or viewing secrets in this mode. It also works for locked stores.
- Activity log: who, which store, what, old and new values, time and IP address. Cover logins, roles, permissions, plans, subscription changes, payments, locks and "log in as". Nobody can edit it from the app, and it must never contain passwords or secrets.
- Plan limits, such as maximum staff, are checked on the server. If a merchant moves to a smaller plan, keep the existing data and only block adding more.
- System admin and platform pages must keep working when every merchant is expired.

## 7. Phases

**Phase 0: Inspect and plan (read-only).** Report:
- The stack, login system, and any roles or permissions that already exist
- Every sidebar menu, submenu, dashboard card and route, with the proposed permission for each
- Every table, marked as store-owned or platform-wide
- Hardcoded Eco Earth BD values, raw queries, jobs, webhooks and caches that need merchant separation
- Whether the storefront and dashboard are one app or several, and how they are hosted
- Proposed database changes, main risks, and anything here that conflicts with the code
- At most five questions that would really change the design, each with your recommendation

Save the approved plan in `docs/saas-plan.md` and update it after each phase. Then stop.

**Phase 1: Merchant separation.** Merchant table, `merchant_id`, central filter, domain lookup, existing data moved to Eco Earth BD, per-merchant settings, isolation tests.

**Phase 2: Roles and permissions.** Permission list, server checks on every route, filtered sidebar and dashboard, system roles, merchant roles.

**Phase 3: Subscription and lock.** Plans, dates, lock rules, locked pages, payments, renewal, reminders.

**Phase 4: System admin panel.** All system admin screens, including merchant creation and "Log in as merchant".

**Phase 5: Merchant staff screens.** Staff, roles, My Subscription, store activity log.

**Phase 6: Final check.** Full tests, security review of every route, and a written go-live guide with backup, migration and rollback steps.

Do not put a second real merchant on the system until the Phase 1 isolation tests pass and Phase 6 is complete.

## 8. Tests that must pass

1. Merchant A cannot view, edit, delete, export or download anything of merchant B, by page, API or changed ID.
2. Two merchants can use the same SKU, coupon code and customer phone number.
3. Staff without `orders.view` cannot open orders by menu, direct URL or API.
4. A merchant admin who sends a permission the store does not have, through the API, is rejected.
5. Removing a module from a merchant removes it from their staff on the next request.
6. A dashboard route with no permission assigned is denied. A test lists all routes to catch new ones.
7. The store works at 23:59:59 Asia/Dhaka on the end date and is locked at 00:00:00, with cron turned off.
8. A user already logged in is blocked once the store expires.
9. With grace days set, the store works during grace and locks after it.
10. Early renewal adds to the current end date. Late renewal starts from the approval date. Double approval extends once.
11. Payment on a suspended store does not unlock it.
12. A payment or courier update for an existing order is still saved while the store is locked.
13. Staff cannot raise their own access, and a merchant account cannot open the system admin panel.
14. A deactivated user loses access immediately.
15. After migration, Eco Earth BD has the same number of products, orders and customers, the same order totals and the same public URLs as before.

A phase is finished only when its tests pass. Show me the real test output. If something fails or was not tested, say so clearly.

**Begin with Phase 0 now. Do not change any files yet.**
