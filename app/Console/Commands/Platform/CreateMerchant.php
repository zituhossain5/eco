<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantDomain;
use App\Platform\MerchantContext;
use App\Platform\StoreProvisioner;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use App\Subscriptions\SubscriptionProblem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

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
 * The platform rows are written only after the store database is ready, so a failure
 * leaves neither a half-made database nor a merchant without one.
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

    public function handle(MerchantContext $context, StoreProvisioner $provisioner, SubscriptionManager $subscriptions): int
    {
        $slug = (string) $this->argument('slug');
        $name = trim((string) $this->argument('name'));
        $database = (string) $this->option('database');
        $existing = (bool) $this->option('existing');
        $hosts = array_values(array_unique(array_map([MerchantDomain::class, 'normalizeHost'], (array) $this->option('domain'))));

        if ($error = $this->validationError($slug, $name, $database, $hosts, $existing)) {
            $this->error($error);

            return self::FAILURE;
        }
        try {
            $period = $this->newPeriod();
        } catch (SubscriptionProblem $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $merchant = new Merchant([
            'name' => $name,
            'slug' => $slug,
            'db_database' => $database,
            'storage_key' => $existing ? null : $slug,
        ]);
        $connection = $context->registerConnection('store_provisioning', $merchant);

        try {
            $objects = (int) DB::connection($connection)->selectOne('SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->c;
        } catch (Throwable $e) {
            $this->error("Cannot open database {$database}: {$e->getMessage()}");

            return self::FAILURE;
        }
        if ($existing && $objects === 0) {
            $this->error("Database {$database} is empty; --existing is for a database that already holds a store.");

            return self::FAILURE;
        }
        if (! $existing && $objects > 0) {
            $this->error("Database {$database} is not empty. Use an empty database, or --existing to register a store that is already in it.");

            return self::FAILURE;
        }

        $provisioned = false;
        try {
            if (! $existing) {
                $password = (string) $this->secret('Password for the store admin (not shown)');
                if (mb_strlen($password) < 8) {
                    $this->error('The password must have at least 8 characters.');

                    return self::FAILURE;
                }
                $provisioner->provision($connection, $name);
                $provisioned = true;
                $provisioner->createOwner($connection, $this->option('admin-name') ?: 'Store admin', (string) $this->option('admin-email'), $password);
            }

            DB::connection('platform')->transaction(function () use ($merchant, $hosts, $subscriptions, $period) {
                $merchant->save();
                $subscriptions->start($merchant, ...$period, reason: 'Store added');
                $platformDomain = (string) config('platform.domain');
                foreach ($hosts as $i => $host) {
                    $merchant->domains()->create([
                        'host' => $host,
                        'type' => $platformDomain !== '' && str_ends_with($host, '.'.$platformDomain) ? 'subdomain' : 'custom',
                        'is_primary' => $i === 0,
                    ]);
                }
            });
        } catch (Throwable $e) {
            if ($provisioned) {
                $provisioner->rollback($connection);
            }
            $this->error('Store not created: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge($connection);
        }

        $this->info("Store \"{$name}\" ({$slug}) added with domain(s): ".implode(', ', $hosts));
        $this->line($this->describe(StoreStatus::of($merchant)));

        return self::SUCCESS;
    }

    private function validationError(string $slug, string $name, string $database, array $hosts, bool $existing): ?string
    {
        $platformDomain = (string) config('platform.domain');

        return match (true) {
            ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $slug) => 'The slug may only use a-z, 0-9 and dashes (max 63).',
            Merchant::where('slug', $slug)->exists() => "A store with slug {$slug} already exists.",
            $name === '' => 'The store name is required.',
            ! preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) => 'Give the store database name with --database (letters, digits, _).',
            Merchant::where('db_database', $database)->exists() => "Database {$database} already belongs to a store.",
            $hosts === [] || in_array('', $hosts, true) => 'Give at least one --domain.',
            MerchantDomain::whereIn('host', $hosts)->exists() => 'One of these domains already belongs to a store.',
            $platformDomain !== '' && in_array($platformDomain, $hosts, true) => 'The platform domain itself cannot belong to a store.',
            $this->usesReservedName($hosts, $platformDomain) => 'That subdomain is reserved for the platform.',
            ! $existing && ! filter_var((string) $this->option('admin-email'), FILTER_VALIDATE_EMAIL) => 'Give the first staff account with --admin-email.',
            default => null,
        };
    }

    private function usesReservedName(array $hosts, string $platformDomain): bool
    {
        if ($platformDomain === '') {
            return false;
        }
        foreach (config('platform.reserved_subdomains') as $reserved) {
            if (in_array($reserved.'.'.$platformDomain, $hosts, true)) {
                return true;
            }
        }

        return false;
    }
}
