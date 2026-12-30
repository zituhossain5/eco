<?php

namespace App\Console\Commands\Platform;

use App\Platform\PlatformProblem;
use App\Platform\StoreCreator;
use App\Subscriptions\StoreStatus;
use Illuminate\Console\Command;

/**
 * Adds a store to the platform.
 *
 *  New store:      merchant:create shop "Shop Name" --database=eco_store_shop --domain=shop.example.com --admin-email=owner@shop.test
 *                  The database must exist and be empty; it gets the shared schema and starter rows.
 *  Existing store: merchant:create ecoearth "Eco Earth BD" --database=sass_eco --domain=ecoearthbd.com --existing
 *                  Registers a database that already holds a store. Nothing in it is changed.
 *
 * The subscription starts today for one year unless --start, --length, --end, --no-end, --trial
 * or --plan say otherwise; it can be changed later with merchant:subscription.
 *
 * The work itself is done by App\Platform\StoreCreator, as in the system admin panel.
 */
class CreateMerchant extends Command
{
    use ReadsSubscriptionOptions;

    protected $signature = 'merchant:create
        {slug : Short name, a-z 0-9 and dashes}
        {name : Store name}
        {--database= : Store database name}
        {--domain=* : Domains of the store; the first is the main one}
        {--existing : Register a database that already holds a store, without changing it}
        {--admin-email= : First staff account (new stores)}
        {--admin-name= : Name of that account (default: Store admin)}
        {--plan= : Plan name (default: none = everything, no limits)}
        {--start= : First day, e.g. 2026-12-27 (default: today)}
        {--length= : How long, e.g. "1 year" (default: one year, or as long as the plan)}
        {--end= : Last day, instead of --length}
        {--no-end : No end date}
        {--trial= : Free trial of this length, e.g. "14 days"}';

    protected $description = 'Add a store to the platform (new empty database, or an existing store database)';

    public function handle(StoreCreator $creator): int
    {
        $slug = (string) $this->argument('slug');
        $name = trim((string) $this->argument('name'));
        $database = (string) $this->option('database');
        $existing = (bool) $this->option('existing');
        $email = (string) $this->option('admin-email');
        $hosts = StoreCreator::hosts((array) $this->option('domain'));

        try {
            $creator->check($slug, $name, $database, $hosts, $existing);
            if (! $existing && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new PlatformProblem('Give the first staff account with --admin-email.');
            }
            $period = $this->newPeriod();
            $owner = null;
            if (! $existing) {
                $owner = ['name' => $this->option('admin-name') ?: 'Store admin', 'email' => $email, 'password' => (string) $this->secret('Password for the store admin (not shown)')];
                if (mb_strlen($owner['password']) < 8) {
                    throw new PlatformProblem('The password must have at least 8 characters.');
                }
            }
            [$merchant] = $creator->create($slug, $name, $database, $hosts, $period, $owner);
        } catch (PlatformProblem $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Store \"{$name}\" ({$slug}) added with domain(s): ".implode(', ', $hosts));
        $this->line($this->describe(StoreStatus::of($merchant)));

        return self::SUCCESS;
    }
}
