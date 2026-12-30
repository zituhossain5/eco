# Phase 1: Merchant Separation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One codebase serves many stores. The store comes from the request's domain, and each store reads and writes only its own database, cache, sessions, private files, sitemap and settings.

**Architecture:** A central `platform` database lists merchants and their domains. A global middleware looks up the host, builds a `store_<id>` database connection from the merchant row, and makes it the default. It also points the cache, session files, private disk, mail settings and site URL at that store. Everything is behind `PLATFORM_ENABLED`: when it is false, the app behaves exactly as today on the `.env` database. Eco Earth BD's existing database is registered as store #1 without changing a row.

**Tech Stack:** Laravel 12.48, PHP 8.2+ (local 8.3), MySQL 8, PHPUnit feature tests, Blade.

**Spec:** `docs/saas-roles-subscription-prompt.md` §2 and §7 (Phase 1), with the decisions in `docs/saas-plan.md` §6, §7 and §10.

## Global Constraints

- Never run migrations, seeders or destructive commands against the live database, and never deploy. Local databases only (`sass_eco`, `eco_platform`, `eco_store_*`, `*_testing`).
- Tests run only on databases whose names end in `_testing` (`tests/TestCase.php` enforces this; extend it to the platform connection).
- Find the current merchant on the server from the domain. Never trust a merchant id sent by the browser.
- Opening another merchant's record by changing an ID in the URL must return 404.
- Never fall back to Eco Earth BD's credentials for another merchant: when `PLATFORM_ENABLED=true`, nothing per-store is read from `.env`.
- Data is never deleted. Registering Eco Earth BD's database changes no row in it.
- Approved schema changes only: platform tables `merchants` and `merchant_domains`; store table `store_settings`; secret columns widened to `TEXT` and encrypted. Anything else: ask first.
- Timezone for dates: Asia/Dhaka. Files keep CRLF line endings and the existing code style.
- Unknown host with the platform enabled: 404, never the `.env` database.

## Review Focus

1. A session cookie copied from store A to store B's domain must not log anyone in at B. Test in Task 3.
2. Host spelling: `ECO.localhost`, `eco.localhost.` (trailing dot) and `eco.localhost:8080` must find the same store. Test in Task 3.
3. Platform database unreachable while enabled: plain 503, never the `.env` database. Test in Task 3.
4. A secret left in plain text (an interrupted or repeated encryption run) must not crash reading, and running the migration again must not encrypt twice. Test in Task 6.
5. Saving a settings form with a masked secret field left blank keeps the stored secret instead of wiping it. Test in Task 6.

---

## File Structure

| File | Responsibility |
|---|---|
| `config/platform.php` | `enabled`, `domain`, `reserved_subdomains`, default store DB credentials |
| `config/database.php` | adds the `platform` connection |
| `database/migrations/platform/*` | `merchants`, `merchant_domains` (run with `--database=platform --path=database/migrations/platform`) |
| `app/Models/Platform/Merchant.php`, `MerchantDomain.php` | platform models, `$connection = 'platform'` |
| `app/Platform/MerchantContext.php` | `activate()`, `current()`, `forget()`, path helpers; the one place that switches DB, cache, session, disk, mail and URL |
| `app/Platform/StoreProvisioner.php` | loads the store schema plus starter data into an empty database |
| `app/Http/Middleware/IdentifyMerchant.php` | host → merchant → `MerchantContext::activate()` |
| `app/Console/Commands/Platform/*` | `store:dump-schema`, `merchant:create`, `merchants:run`, `store-settings:import-env` |
| `database/schema/store-schema.sql`, `store-starter-data.sql` | the schema a new store gets, and the reference rows it starts with |
| `app/Models/StoreSetting.php` + store migration | per-store key/value settings, replacing what was written into `.env` |
| `tests/Concerns/UsesTwoStores.php`, `tests/Feature/Platform/*` | test databases for two stores, plus the isolation tests |

## Task 1: Platform switch, connection and tables

**Files:**
- Create: `config/platform.php`, `database/migrations/platform/2026_12_26_000001_create_merchants_table.php`, `..._000002_create_merchant_domains_table.php`, `app/Models/Platform/Merchant.php`, `app/Models/Platform/MerchantDomain.php`, `tests/Feature/Platform/PlatformTablesTest.php`
- Modify: `config/database.php`, `phpunit.xml`, `tests/TestCase.php`, `.env.example`

**Interfaces:**
- Produces: `config('platform.enabled'): bool` (env `PLATFORM_ENABLED`, default false); `config('platform.domain')` (env `PLATFORM_DOMAIN`); `config('platform.reserved_subdomains')` = `['www','admin','app','api','mail','webmail','cpanel','ftp','platform','system']`; `config('platform.store_db')` = host/port/username/password from `STORE_DB_*`, falling back to `DB_*`.
- Produces: connection `platform` (env `PLATFORM_DB_DATABASE`, default `eco_platform`; host and credentials fall back to `DB_*`).
- Produces: `merchants` (id, name, slug unique varchar(63), status enum active|suspended default active, db_database, db_host null, db_port null, db_username null, db_password text null, storage_key varchar(63) null, timestamps). A null `storage_key` means legacy paths at the storage root (Eco Earth BD only).
- Produces: `merchant_domains` (id, merchant_id FK cascade, host unique varchar(253) stored lowercase, type enum subdomain|custom, is_primary bool, timestamps).
- Produces: `Merchant` with `$casts = ['db_password' => 'encrypted']`, `domains(): HasMany`, `primaryHost(): ?string`, `isActive(): bool`; `MerchantDomain::normalizeHost(string $host): string` (lowercase, strip port and trailing dot).

- [ ] **Step 1:** Write `PlatformTablesTest`. It runs the platform migrations on `bilaigho_platform_testing`, then checks: `test_merchant_db_password_is_stored_encrypted` (raw column ≠ plain value; model returns the plain value), `test_host_is_unique_and_normalized` (`normalizeHost('ECO.localhost.:8080') === 'eco.localhost'`; a second identical host throws `UniqueConstraintViolationException`).
- [ ] **Step 2:** Run `php artisan test --filter=PlatformTablesTest`. Expected: FAIL (no platform connection).
- [ ] **Step 3:** Add the config, connection, migrations and models. In `phpunit.xml`, force `PLATFORM_DB_DATABASE=bilaigho_platform_testing`. In `TestCase::createApplication`, also refuse a platform database that does not end in `_testing`.
- [ ] **Step 4:** Create `bilaigho_platform_testing` locally (`CREATE DATABASE`) and run the test. Expected: PASS.
- [ ] **Step 5:** Run the full suite. Expected: still 57 errors / 17 failures, no new names.

## Task 2: Store schema file and `merchant:create`

**Files:**
- Create: `app/Console/Commands/Platform/DumpStoreSchema.php`, `app/Console/Commands/Platform/CreateMerchant.php`, `app/Platform/StoreProvisioner.php`, `database/schema/store-schema.sql`, `database/schema/store-starter-data.sql`, `tests/Feature/Platform/CreateMerchantTest.php`

**Interfaces:**
- Consumes: Task 1 models and config.
- Produces: `php artisan store:dump-schema {--from=}`. It writes the two SQL files from a store database using `config('backups.mysqldump_path')`. The schema file is no-data, with no `AUTO_INCREMENT=` values, plus the `migrations` rows. The starter-data file holds the rows of `divisions`, `districts`, `thanas`, `upazilas`, `legacy_district_areas`, `order_statuses`, `permissions`, `roles` (Admin, Super Viser, Salesman only) and `role_has_permissions`. Nothing with credentials is included.
- Produces: `StoreProvisioner::provision(string $connection, string $storeName): void`. It refuses a database that already has tables, loads both files with `unprepared`, and inserts one `general_settings` row (name = store name, status 1, empty strings for `white_logo`, `dark_logo`, `favicon`). On any exception it drops the tables it created, then rethrows.
- Produces: `MerchantContext::connectionFor(Merchant $m): string`. It registers `database.connections.store_<id>` (a copy of `mysql` with the merchant's database and credentials) and returns the name. Task 3 completes the rest of `MerchantContext`.
- Produces: `php artisan merchant:create {slug} {name} --database= --domain=* [--existing] [--admin-email=] [--admin-name=]`. Without `--existing`, it provisions the database, creates the first user with role Admin (password typed at a hidden prompt, never printed) and sets `storage_key = slug`. With `--existing`, it writes nothing to the store database and leaves `storage_key` null. Platform rows are written only after provisioning succeeds, inside one platform transaction. The first `--domain` is primary; the type is `subdomain` when the host ends in `.` + `platform.domain`.

- [ ] **Step 1:** Write `CreateMerchantTest`:
  - `test_new_store_gets_schema_and_starter_rows_only`: the table count equals the schema file's, `order_statuses` count equals Eco's, and `products`, `orders`, `customers`, `payment_gateways`, `courierapis` and `sms_gateways` are all 0.
  - `test_existing_database_is_registered_without_changes`: seed products, orders with totals, and customers into store A. Record the counts, `SUM(amount)` and the `route('product', $slug)` path. Run with `--existing` and assert all of them are identical (prompt test 15).
  - `test_failed_provisioning_leaves_no_merchant_and_no_tables`: point at a database whose schema load fails. Assert no `merchants` row and 0 tables.
  - `test_refuses_non_empty_database_without_existing`.
- [ ] **Step 2:** Run it. Expected: FAIL (command not found).
- [ ] **Step 3:** Implement. Generate the two SQL files once from `sass_eco` and commit them.
- [ ] **Step 4:** Run it. Expected: PASS.

## Task 3: Merchant context, domain lookup and isolation tests

**Files:**
- Create: `app/Platform/MerchantContext.php` (complete it), `app/Http/Middleware/IdentifyMerchant.php`, `tests/Concerns/UsesTwoStores.php`, `tests/Feature/Platform/MerchantIsolationTest.php`
- Modify: `bootstrap/app.php` (insert `IdentifyMerchant` right after `TrustProxies` in the global list), `app/Providers/AppServiceProvider.php` (register `MerchantContext` as a singleton)

**Interfaces:**
- Consumes: `Merchant`, `MerchantDomain::normalizeHost`, `connectionFor`, `StoreProvisioner`.
- Produces: `MerchantContext` (singleton):
  - `activate(Merchant $m, ?Request $r = null): void`. It sets the default DB connection to `store_<id>`. It uses cache store `merchant`, cloned from the configured default store: file path `storage/framework/cache/data/merchants/<id>`, other drivers get prefix `m<id>_`; then `Cache::forgetDriver('merchant')`. Session files go to `storage/framework/sessions/merchants/<id>` and the session cookie becomes `<base>_m<id>`. The `private` disk root is `storage/app/private` when `storage_key` is null, otherwise `storage/app/private/merchants/<key>`. `app.url` is the request root, or `https://` + primary host on CLI. `app.name` is `GeneralSetting::current()?->name`. Mail settings apply from Task 5.
  - `current(): ?Merchant`, `forget(): void` (back to `.env` default connection and config), `sitemapPath(): string` (`storage/app/sitemaps/<id>.xml`, or `default.xml` when disabled).
- Produces: `IdentifyMerchant`. When disabled, it does nothing. When enabled, it normalizes the host. A reserved subdomain of `platform.domain`, the bare platform domain, or an unknown host gets `abort(404)`. If the platform DB throws, it returns a plain 503. Otherwise it activates the merchant.
- Produces: `UsesTwoStores` trait. It ensures `bilaigho_platform_testing` (platform migrations) and `bilaigho_store_b_testing` (schema copied from `bilaigho_web_testing` with `CREATE TABLE b.t LIKE a.t`, once per process). It registers merchant A (`a.saas.test` → `bilaigho_web_testing`) and B (`b.saas.test` → `bilaigho_store_b_testing`), turns `platform.enabled` on, and in `tearDown` deletes the rows each test inserted and calls `forget()`.

- [ ] **Step 1:** Write `MerchantIsolationTest`, every request made with full URLs (`http://a.saas.test/...`):
  - `test_each_host_reads_its_own_store`: the same product slug and SKU in A and B with different names; each host shows only its own name (prompt test 2 for SKU).
  - `test_same_coupon_code_and_customer_phone_allowed_in_both_stores` (prompt test 2).
  - `test_record_id_from_other_store_is_404`: a product that exists only in B, id N. As A's admin, GET A's product edit route for id N → 404 (prompt test 1, changed ID).
  - `test_admin_of_a_is_not_admin_at_b`: as A's admin, the admin dashboard at B redirects to B's login.
  - `test_copied_session_cookie_does_not_carry_login` (file session driver for this test): log in at A, then send the same cookie value, under both A's and B's cookie names, to B's admin. Expected: redirect to login.
  - `test_cache_is_separate`: `Cache::put('general_setting', 'A')` under A's context; under B, `Cache::get` returns null (file cache driver for this test).
  - `test_unknown_and_reserved_hosts_return_404`: `x.saas.test`, `admin.saas.test` and `saas.test`, with `platform.domain = saas.test`.
  - `test_host_spelling_finds_same_store`: `A.SAAS.TEST`, a trailing dot, and a port.
  - `test_platform_db_down_returns_503_not_default_store`: break the platform DB name. Expected: 503, and the body does not contain A's or the `.env` store's product.
  - `test_disabled_platform_serves_env_database_as_before`.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement `MerchantContext` and `IdentifyMerchant`, and wire the middleware.
- [ ] **Step 4:** Run it. Expected: PASS. Run the full suite: no new failures (the platform is disabled by default).

## Task 4: Per-store commands, schedule, sitemap and robots.txt

**Files:**
- Create: `app/Console/Commands/Platform/RunForMerchants.php`, `tests/Feature/Platform/RunForMerchantsTest.php`, `tests/Feature/Platform/SitemapRobotsTest.php`
- Modify: `routes/console.php`, `routes/web.php` (sitemap route; new `/robots.txt` route), `app/Console/Commands/GenerateSitemap.php`, `app/Console/Commands/CleanProductSlugs.php`, `app/Http/Controllers/Admin/SitemapController.php`
- Delete: `robots.txt` (its rules move into the route unchanged, except the `Sitemap:` line, which is built from the current host)

**Interfaces:**
- Consumes: `MerchantContext::activate/forget/sitemapPath`.
- Produces: `php artisan merchants:run {cmd} {--merchant=*}`. For each active merchant (or the given slugs) it activates, calls `Artisan::call($cmd)`, prints `slug: ok|failed (message)`, and calls `forget()`. One store failing does not stop the rest; the exit code is 1 if any failed. When the platform is disabled it runs the command once.
- Schedule: `sitemap:generate`, `courier:check-status` and `courier:prune-payloads` go through `merchants:run` when the platform is enabled. The backups stay on the `.env` database (Eco Earth BD); per-store backups come in Phase 4/6. The courier frequency is read from the `.env` database's `cron_job_settings` for all stores, which is noted in `docs/saas-plan.md`.
- The sitemap is written to and served from `MerchantContext::sitemapPath()`, outside the web root, so Apache cannot serve one store's file to another.

- [ ] **Step 1:** Write the tests:
  - `test_runs_command_once_per_active_merchant_on_its_own_database`: a test-only command records `DB::connection()->getDatabaseName()`; expect A's and B's database names, and not suspended C's.
  - `test_failure_in_one_store_continues_others`.
  - `test_sitemap_is_per_store`: generate under A and B; `GET http://b.saas.test/sitemap.xml` contains only B's product URL.
  - `test_robots_points_at_own_sitemap`: the body contains `Sitemap: http://a.saas.test/sitemap.xml` and not `bilaighor`.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run them. Expected: PASS. Also check that `/robots.txt` and `/sitemap.xml` on `eco.localhost` return 200 through Apache.

## Task 5: Per-store settings instead of `.env`

**Files:**
- Create: store migration `database/migrations/2026_12_26_100000_create_store_settings_table.php`, `app/Models/StoreSetting.php`, `app/Console/Commands/Platform/ImportEnvSettings.php`, `tests/Feature/Platform/StoreSettingsTest.php`
- Modify: `EmailSettingController`, `ApiIntegrationController` (drop `updateEnvFile`), `GeneralSettingController` (stop writing `APP_NAME`), `UddoktaPayController` (read the `uddoktapay` `PaymentGateway` row: `app_key`, `base_url`), `BkashController` and `AamarPayController` (`env('APP_URL')` → `url('/')`), `CustomerController` (`env('MAIL_FROM_ADDRESS')` → `config('mail.from.address')`; the BD Courier key through `BdCourierService`), `BdCourierService`, `FacebookCapiService`, `FacebookAdsService`, `config/courier_tracking.php` (remove the hard-coded Pathao secret default), `MerchantContext::activate` (apply mail settings)
- Also add `store_settings` to `database/schema/store-schema.sql` by re-running `store:dump-schema`

**Interfaces:**
- Produces: `store_settings` (id, key varchar(100) unique, value text null, timestamps).
- Produces: `StoreSetting::get(string $key, mixed $default = null): mixed`, `StoreSetting::put(string $key, ?string $value): void`, `StoreSetting::mailConfig(): array`. Keys: `mail_mailer`, `mail_host`, `mail_port`, `mail_username`, `mail_password`, `mail_encryption`, `mail_from_address`, `mail_from_name`. `mail_password` is stored with `Crypt::encryptString`.
- Produces: `App\Platform\Platform::envFallback(mixed $value): mixed`. It returns `$value` when the platform is disabled and null when enabled. Every remaining `.env` fallback for a per-store credential goes through it (BD Courier, Facebook CAPI/Ads, Shurjopay).
- Mail rule: store settings win. With the platform disabled, an empty setting falls back to `.env` (today's behaviour). With it enabled, there is no fallback, and mail without settings uses the `log` mailer.
- Produces: `php artisan store-settings:import-env` copies `MAIL_*` from `.env` into the current store's `store_settings` (for Eco Earth BD, run as `merchants:run store-settings:import-env --merchant=ecoearth`). It does not overwrite keys that already exist.

- [ ] **Step 1:** Write `StoreSettingsTest`:
  - `test_email_settings_save_to_database_not_env_file`: hash `.env` before and after the POST and compare; read back the row.
  - `test_mail_config_follows_the_store`: A has `mail_host=smtp.a.test`, B has none, platform enabled; during B's request `config('mail.mailers.smtp.host')` is not `smtp.a.test` and the default mailer is `log`.
  - `test_disabled_platform_still_uses_env_mail_when_unset`.
  - `test_uddoktapay_reads_gateway_row`.
  - `test_env_fallback_off_when_enabled`.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement. Then `grep -rn "env(" app` must show only `DemoModeMiddleware`, `ErrorLogController` (log level) and calls wrapped in `Platform::envFallback`.
- [ ] **Step 4:** Run it. Expected: PASS. Full suite: no new failures.

## Task 6: Encrypt secrets and show them masked

**Files:**
- Create: store migration `database/migrations/2026_12_26_100100_encrypt_store_secrets.php`, `app/Support/SecretInput.php`, `tests/Feature/Platform/SecretsTest.php`
- Modify: models `SmsGateway`, `Courierapi`, `PaymentGateway`, `FacebookCapiSetting`, `FacebookPageSetting`, `AdsAnalyticsSetting` (add `encrypted` casts), plus the admin controllers and Blade forms that show those fields (find them with `grep -rnE "(api_key|secret_key|client_secret|app_secret|app_key|password_g|auth_value|access_token|page_access_token|refresh_token|->password)" resources/views/backEnd app/Http/Controllers/Admin`)

**Interfaces:**
- Columns that become `TEXT` and are encrypted: `sms_gateways.api_key, auth_value, password_g`; `courierapis.api_key, secret_key, client_secret, password, token`; `payment_gateways.app_key, app_secret, password`; `facebook_capi_settings.access_token`; `facebook_page_settings.page_access_token`; `ads_analytics_settings.access_token, app_secret, client_secret, refresh_token`. Usernames and client IDs stay as they are.
- Migration `up`: change the column types, then encrypt each non-empty value that does not already decrypt (so it is safe to run twice). `down`: decrypt back to plain text and leave the types as `TEXT`.
- Produces: `SecretInput::keepIfBlank(array $input, array $fields): array`, which drops blank secret fields so an update keeps the stored value. Forms render secret inputs with `value=""` and the placeholder `Saved — leave blank to keep` when a value exists.
- Before adding casts, check that no code writes these columns around the model: `grep -rnE "(Courierapi|SmsGateway|PaymentGateway|FacebookCapiSetting|FacebookPageSetting|AdsAnalyticsSetting)::(where|query).*->update\("` must stay empty, and no `DB::table('<those tables>')` may write.

- [ ] **Step 1:** Write `SecretsTest`:
  - `test_secret_is_encrypted_in_database_and_readable_through_model`.
  - `test_encrypt_migration_is_idempotent_and_tolerates_mixed_rows`: one plain and one already-encrypted row; run `up` twice; both read back as the original value.
  - `test_blank_secret_field_keeps_stored_value`: POST the courier API form with an empty `api_key`; the stored value is unchanged.
  - `test_form_never_prints_secret`: the GET body does not contain the plain secret.
- [ ] **Step 2:** Run it. Expected: FAIL.
- [ ] **Step 3:** Implement. Re-run `store:dump-schema` so new stores get the `TEXT` columns.
- [ ] **Step 4:** Run it. Expected: PASS. Full suite: no new failures.

## Task 7: Local hand-check setup, docs and phase commit

**Files:**
- Modify: `.env` (local only: `PLATFORM_ENABLED=true`, `PLATFORM_DOMAIN=saas.localhost`, `PLATFORM_DB_DATABASE=eco_platform`), `docs/saas-plan.md` (Phase 1 marked done, test output, production steps, known limits)
- Outside the repo: `C:\laragon\etc\apache2\sites-enabled\saas.localhost.conf` (`ServerName saas.localhost`, `ServerAlias *.saas.localhost`, same folder as eco.localhost)

- [ ] **Step 1:** Locally, create `eco_platform` and `eco_store_demo`. Run the platform migrations on `eco_platform`. Back up `sass_eco` with mysqldump into the scratchpad, then run the two store migrations on `sass_eco` (local copy only).
- [ ] **Step 2:** `merchant:create ecoearth "Eco Earth BD" --database=sass_eco --domain=eco.localhost --domain=ecoearth.saas.localhost --existing`, then `merchant:create demo "Demo Store" --database=eco_store_demo --domain=demo.saas.localhost --admin-email=...`, then `merchants:run store-settings:import-env --merchant=ecoearth`.
- [ ] **Step 3:** Through Apache (after a Laragon reload): `eco.localhost` and `ecoearth.saas.localhost` show Eco Earth BD's products; `demo.saas.localhost` shows an empty store; `x.saas.localhost` is 404; logging in at one does not log in at the other.
- [ ] **Step 4:** Run the full suite and compare it with the baseline (57 errors / 17 failures). Paste the real totals into `docs/saas-plan.md`.
- [ ] **Step 5:** Write the production steps in `docs/saas-plan.md`: backup (cPanel database download plus the files), creating `platform` in cPanel MySQL Databases, `.env` keys, SSH commands in order, deleting the root `robots.txt` and `sitemap.xml` on the server, checks, and rollback (restore the database backup, deploy the previous commit, set `PLATFORM_ENABLED=false`).
- [ ] **Step 6:** Commit on `saas/phase-1`, with only the Phase 1 files.

## Not in Phase 1 (on purpose)

- **Per-store upload folders.** Public images keep the shared `public/uploads/<type>/` folders. Every upload gets a random UUID name (`ImageUpload::store`), and each store's database lists only its own files, so stores cannot overwrite or open each other's uploads. Moving to `public/uploads/<store>/…` touches about 25 upload spots and 10 path checks, and is better done once vendor/reseller code is gone. Proposed for Phase 6, unless you want it now.
- **Clear Cache button** still runs `optimize:clear` for the whole server, which your cPanel deploys rely on. A "clear my store's cache" version comes in Phase 2, with the system-only tools.
- **Google/Facebook customer login** uses one OAuth app from `.env`. Each store domain must be added as an allowed redirect URL in Google and Facebook, or the login is hidden for stores without it. Decided in Phase 4.
- Store lock, subscriptions, permissions and the system admin panel: Phases 2–4.
