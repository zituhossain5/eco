# Go-live guide

How to move the live Eco Earth BD site onto the platform, how to check it, how to go back, and how to add the next store later. The order below replaces the separate "Production steps" of each phase in `saas-plan.md`.

The whole move, and going back, was rehearsed on a copy of the database on 2026-12-29 (`saas-plan.md` §18). It was not tried on the real server, because that is yours to do.

Names used here:

| Written here | Means |
|---|---|
| `~/public_html/eco` | the live site folder |
| `~/repositories/eco` | the cPanel copy of the git repository |
| `<prefix>` | your cPanel database prefix |
| `<eco database>` | the database in `DB_DATABASE` of the live `.env` |
| panel | `https://admin.mamunshaque.com`, for your company only |

Plan one to two quiet hours, for example late in the evening. The shop shows a "be right back" page for about 15 minutes. Everybody is logged out once and unfinished shopping carts are emptied.

---

## 1. Before the day

Do not start until every line is ticked.

- [ ] **SSH works** (cPanel → SSH Access, or ask the hosting company). `cd ~/public_html/eco && php artisan --version` must answer "Laravel Framework 12…", and `php -v` must say 8.2 or newer. The move cannot be done without it.
- [ ] **PHP `fileinfo` is on** (cPanel → Select PHP Version → Extensions). Without it picture uploads fail.
- [ ] **Web addresses.** In cPanel → Domains, `admin.mamunshaque.com` and `ecoearth.mamunshaque.com` (or `*.mamunshaque.com`) exist and use the **same folder** as the shop, `public_html/eco`. In SSL/TLS Status each has a valid certificate.
- [ ] **Platform database.** cPanel → MySQL Databases → create `<prefix>_platform` and add the site's database user to it with ALL PRIVILEGES.
- [ ] **Main admin account.** In phpMyAdmin → `<eco database>` → `users`, row 1 (your main admin) has `status` = 1, and so does everybody who must keep working. From now on 0 means "cannot log in".
- [ ] **Google Drive backup works.** Site Settings → Backup Management: "Connection: Connected", "mysqldump status: Available", and "Last successful upload" is from last night. If not, set it up first (`GOOGLE_DRIVE_DATABASE_BACKUPS.md`).
- [ ] **New return address for Google.** After the move this page is opened from the panel, on another address. In the Google Cloud console → Credentials → your OAuth client → Authorized redirect URIs, add `https://ecoearth.mamunshaque.com/admin/backups/google/callback`. Check that the app is "In production" there; in "Testing" Google ends the connection after 7 days.
- [ ] **In the live `.env`:**
  - `APP_DEBUG=false` and `APP_ENV=production`.
  - `SESSION_DOMAIN` is empty or not there. With `ecoearthbd.com` in it nobody could log in to the panel.
  - `APP_KEY` is also saved somewhere outside the server. **It must never change.** Payment, courier and SMS keys and the two-step logins cannot be read without it.
- [ ] **Two people for the panel**, each with Google or Microsoft Authenticator on their phone, so that one lost phone never locks you out.
- [ ] **The code is on GitHub.** Do this last, on the day itself: until then `master` stays free for a small urgent fix of the live site. `saas/before-second-store` contains Phase 6 and all earlier phases, so only this branch is merged. On your computer:
  ```
  git checkout master
  git merge --no-ff saas/before-second-store
  git push origin master
  ```
  Pushing changes nothing on the live site yet.

## 2. Close the shop and make the backup

Work over SSH in the live folder. Keep this window open until the end.

```
cd ~/public_html/eco
git -C ~/repositories/eco log -1 --format=%H        # write this down: the old version
php artisan down --secret="<a long word only you know>"
```

You can still look at the closed site yourself: open `https://ecoearthbd.com/<that long word>` once.

Now the backup. It is taken **after** closing, so no order is missing in it.

1. phpMyAdmin → `<eco database>` → Export → Quick → SQL. Download it and check that the file is not empty.
2. `cp .env ~/env-before-platform`
3. In cPanel File Manager: compress `public_html/eco` to a zip and download it. This also holds all pictures and private files.

**Do not go on without these three files on your own computer.**

## 3. Put the new code in place

1. Add to the live `.env`. Leave the platform **off** for now:
   ```
   PLATFORM_ENABLED=false
   PLATFORM_DOMAIN=mamunshaque.com
   PLATFORM_DB_DATABASE=<prefix>_platform

   # Change the line that is already there
   GOOGLE_DRIVE_REDIRECT_URI=https://ecoearth.mamunshaque.com/admin/backups/google/callback

   # The mail account of your company, for reminders and password links
   PLATFORM_MAIL_HOST=
   PLATFORM_MAIL_PORT=587
   PLATFORM_MAIL_USERNAME=
   PLATFORM_MAIL_PASSWORD=
   PLATFORM_MAIL_ENCRYPTION=tls
   PLATFORM_MAIL_FROM_ADDRESS=
   PLATFORM_MAIL_FROM_NAME=
   ```
   Without the mail account, reminders are not sent and you copy password links by hand.
2. cPanel → Git Version Control → Manage → Update from Remote → Deploy HEAD Commit. "Last Deployed SHA" must be the new version. No new packages are needed, so `composer` is not used.
3. Remove the files the new version no longer has; the deploy only adds and replaces. Copy the whole block:
   ```
   cd ~/public_html/eco
   rm -f user.apk robots.txt sitemap.xml routes/api.php config/business.php database/seeders/PermissionTableSeeder.php
   rm -f app/Console/Commands/InitializeVendorWallets.php app/Helpers/ResellerOrderHelper.php
   rm -rf app/Http/Controllers/Api app/Http/Controllers/Vendor app/Http/Controllers/Reseller
   ( cd app/Http/Controllers/Admin && rm -f PermissionController.php Reseller*Controller.php Vendor*Controller.php SuperLoginController.php WholesaleProductController.php )
   ( cd app/Http/Middleware && rm -f DisableLegacyCommerceFeatures.php Reseller*.php VendorMiddleware.php )
   ( cd app/Models && rm -f Reseller*.php Vendor*.php WholesaleProduct*.php )
   ( cd resources/views && rm -rf reseller backEnd/permissions backEnd/reseller backEnd/reseller_orders backEnd/vendor )
   ( cd resources/views && rm -f backEnd/auth/super-login.blade.php backEnd/product/index.blade.php frontEnd/layouts/pages/sellers.blade.php frontEnd/layouts/pages/vendor-shop.blade.php )
   ( cd resources/views/vendor && rm -rf layouts partials products refunds verification withdrawals analytics.blade.php customers.blade.php dashboard.blade.php orders.blade.php products.blade.php settings.blade.php )
   ```
   `robots.txt` and `sitemap.xml` are now made by the app for each store. An old copy in the folder would be shown instead.

## 4. Move the store

Run these one at a time and read each answer. **If one shows an error, stop and go to section 7.**

```
php artisan optimize:clear
php artisan migrate:status | grep -i pending
```
This must list exactly three lines: `create_store_settings_table`, `encrypt_store_secrets` and `convert_staff_permissions`. If there are more, stop and ask first.

```
php artisan store:snapshot --save=storage/app/before.json
```
Writes down how many products, orders and customers there are, the order totals and every public address.

```
php artisan migrate --force
php artisan migrate --database=platform --path=database/migrations/platform --force
```

```
php artisan merchant:create ecoearth "Eco Earth BD" --database=<eco database> --domain=ecoearthbd.com --domain=www.ecoearthbd.com --domain=ecoearth.mamunshaque.com --existing
php artisan merchant:subscription ecoearth --start=<launch date, like 2026-12-27> --length="1 year" --expired-access=view_only --reason="Launch date"
```
The launch date must be today or earlier. With a later date the shop stays closed until that day. You can change it later in the panel.

```
php artisan platform:user-create <your email> --name="<your name>" --role=admin
```

Now switch the platform on: change `PLATFORM_ENABLED=false` to `PLATFORM_ENABLED=true` in `.env`, then:

```
php artisan optimize:clear
php artisan merchants:run store-settings:import-env --merchant=ecoearth
php artisan merchants:run sitemap:generate
php artisan merchants:run "store:snapshot --compare=storage/app/before.json" --merchant=ecoearth
```
The last answer must be **"Nothing is different."** It means the same products, customers, orders, order totals and public addresses as before.

## 5. Check, then open the shop

First with your secret address from section 2, while the shop is still closed for others:

- [ ] Home page, a category, a product with its pictures, search.
- [ ] `https://ecoearthbd.com/robots.txt` names the sitemap of ecoearthbd.com, and `/sitemap.xml` opens.
- [ ] Log in at `https://ecoearthbd.com/login`. Dashboard, Orders, Products and Users open, and an old order shows the right total.
- [ ] The Payment, Courier, SMS and Email settings say "Saved — leave blank to keep" where you had keys. Send a test email.
- [ ] Courier settings: **a Steadfast token is saved**, and the same token is in the Steadfast dashboard. Without it the shop asks Steadfast's server about each message instead of trusting it, which is safe but slower.

Then open the shop:

```
php artisan up
rm storage/app/before.json
```

- [ ] Place a real small order as a customer, with cash on delivery. You see the order page, and it is in the dashboard. Cancel it.
- [ ] If you use bKash, aamarPay or UddoktaPay: pay one small order. It becomes "paid" by itself.
- [ ] `https://admin.mamunshaque.com`: log in, set up the code on your phone and **keep the recovery codes on paper**. Then add the second system admin.
- [ ] In the panel: Settings → payment numbers and support contact. Stores → Eco Earth BD shows the right end date.
- [ ] **Backups of all databases:** over SSH `php artisan backup:database-to-drive`. It must say "saved" for Platform and for Eco Earth BD, and the panel's Overview shows both as "Saved".
- [ ] `https://ecoearthbd.com/system/login` and `https://ecoearthbd.com/register` show "not found".
- [ ] Send one parcel by courier. Its status changes by itself within the next hour.
- [ ] Log in as one ordinary staff member. They see only their own menus.

The cron line in cPanel (`schedule:run`, every minute) stays as it is.

## 6. The first week

- Look once a day at the Orders page and at `storage/logs/laravel.log`.
- **Backups.** Every night at 02:00 the platform and every store are saved in Google Drive, each in its own file: `platform-db-…`, `store-1-ecoearth-db-…`. Look at Backups on the panel's Overview once a week: every line must be green. "Late" means nothing was saved for 36 hours.
- If Google asks to connect again: panel → Stores → Eco Earth BD → Log in as merchant → Site Settings → Backup Management. Only a system admin can open that page.
- **Pictures are not in these backups**, and neither is `.env`. Keep your hosting company's backup of the files switched on, and keep `APP_KEY` safe: without it the saved keys inside a backup cannot be read.
- To use a backup: download the file from Google Drive, make a new empty database, import the file there in phpMyAdmin and look at it before you replace anything.
- Keep the backup from section 2 for at least three months.

## 7. Going back

Take only as many steps as you need. **Steps A and B lose no orders.**

**A. Switch the platform off** (one minute). In `.env` set `PLATFORM_ENABLED=false`, then:
```
php artisan optimize:clear
php artisan up
```
The new code then runs as one shop, as before. The panel is closed. People are logged out once more.

**B. Put the old code back.**
```
cd ~/public_html/eco
php artisan down
php artisan optimize:clear
php artisan migrate:rollback --force
```
It must name exactly the three steps from section 4. It turns the keys back into the old form, so it has to run **before** the old code comes back. Then:
```
git -C ~/repositories/eco checkout <the old version from section 2>
```
cPanel → Git Version Control → Deploy HEAD Commit. Then take `robots.txt` out of your zip and put it back, and:
```
php artisan optimize:clear
php artisan up
```
Later: `git -C ~/repositories/eco checkout master`. The platform database can stay; the old code does not use it.
Staff: before this step, give anybody who has one of the new roles (such as Manager) another role.

**C. Last resort: put the backup back.** Orders placed since the move are lost, so first export the database once more. Then in phpMyAdmin empty `<eco database>` and import the file from section 2, copy `~/env-before-platform` to `.env`, and do the code part of step B.

If only the dates are wrong and the shop is closed because of it, you do not need any of this: `php artisan merchant:subscription ecoearth --no-end --reason="Open again"` opens it at once.

## 8. Adding the next store

Only after Eco Earth BD has run well for some days.

1. cPanel → MySQL Databases: make an **empty** database and add the site's database user with ALL PRIVILEGES.
2. The store's own domain, if it has one: cPanel → Domains, the same folder `public_html/eco`, with an SSL certificate. `<name>.mamunshaque.com` works at once if `*.mamunshaque.com` is set up.
3. Panel → Stores → Create store: name, short name, database, owner, plan and dates. The owner gets a link to choose a password.
4. The owner fills in: logo, contact, delivery charges, **email settings**, payment keys, SMS and courier keys. Nothing is shared with Eco Earth BD. Until email is set up, that store sends no email.
5. For couriers: each store has its own web address and secret, shown in its courier settings. For Steadfast the store **must save a token**.
6. "Continue with Google" and "Facebook" do not appear in new stores, because the login keys belong to Eco Earth BD.
7. Its pictures are kept in `public/uploads/stores/<short name>/`.
8. The new database is in the backup from the next night on. Check it: `php artisan backup:database-to-drive` must say "saved" for the new store.

Check for every new store: open a product of store 1 on the address of store 2 (must be "not found"), and log in to store 2 with a store 1 account (must be refused).

## 9. Rules that always hold

- Never change `APP_KEY`.
- Never run `migrate:fresh`, `migrate:refresh` or `db:wipe` on the server. They empty the database.
- After every later update, run the database steps for all stores: `php artisan merchants:run "migrate --force"`, and for the platform `php artisan migrate --database=platform --path=database/migrations/platform --force`.
- Lost phone and lost recovery codes: `php artisan platform:user-link <email> --reset-2fa` over SSH.
