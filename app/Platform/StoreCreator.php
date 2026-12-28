<?php

namespace App\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantDomain;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Adds a store to the platform: its database with the shared schema and starter rows, the owner
 * account, domains and first subscription period. Used by the panel and by merchant:create.
 *
 * The platform rows are written only after the store database is ready, so a failure leaves
 * neither a half-made database nor a merchant without one.
 */
class StoreCreator
{
    private const CONNECTION = 'store_provisioning';

    public function __construct(
        private readonly MerchantContext $merchants,
        private readonly StoreProvisioner $provisioner,
        private readonly SubscriptionManager $subscriptions,
        private readonly Activity $activity,
    ) {
    }

    /**
     * Refuses what cannot work, without changing anything.
     *
     * @param  list<string>  $hosts  the first is the main domain
     * @param  bool  $existing  the database already holds a store and is left exactly as it is
     */
    public function check(string $slug, string $name, string $database, array $hosts, bool $existing = false): void
    {
        $problem = match (true) {
            ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $slug) => ['slug', 'The short name may only use a-z, 0-9 and dashes (max 63).'],
            Merchant::where('slug', $slug)->exists() => ['slug', "A store with the short name {$slug} already exists."],
            $name === '' => ['name', 'The store name is required.'],
            ! preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) => ['database', 'Give the name of the store database (letters, digits, _).'],
            Merchant::where('db_database', $database)->exists() => ['database', "Database {$database} already belongs to a store."],
            $hosts === [] => ['domain', 'Give at least one domain.'],
            default => null,
        };
        if ($problem) {
            throw new PlatformProblem($problem[1], $problem[0]);
        }
        foreach ($hosts as $host) {
            if ($problem = StoreDomains::problem($host)) {
                throw new PlatformProblem($problem, StoreDomains::type($host) === 'subdomain' ? 'slug' : 'custom_domain');
            }
        }

        $connection = $this->connect(new Merchant(['db_database' => $database]));
        try {
            $objects = (int) DB::connection($connection)->selectOne('SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->c;
        } catch (Throwable $e) {
            report($e);
            throw new PlatformProblem("The database {$database} cannot be opened. Check its name, and that the database user of this site has all rights on it.", 'database');
        } finally {
            DB::purge($connection);
        }
        if ($existing && $objects === 0) {
            throw new PlatformProblem("Database {$database} is empty; an existing store was expected in it.", 'database');
        }
        if (! $existing && $objects > 0) {
            throw new PlatformProblem("Database {$database} is not empty. A new store needs an empty database.", 'database');
        }
    }

    /**
     * @param  array  $period  arguments for SubscriptionManager::start()
     * @param  ?array{name: string, email: string, password: string}  $owner  null for an existing database
     * @return array{0: Merchant, 1: ?int} the store and the owner's users.id
     */
    public function create(string $slug, string $name, string $database, array $hosts, array $period, ?array $owner, string $expiredAccess = 'closed'): array
    {
        // A failed build empties the database, so nobody else may be building in it.
        $lock = 'store-build:'.md5($database);
        $platform = DB::connection('platform');
        if ((int) $platform->selectOne('SELECT GET_LOCK(?, 0) AS got', [$lock])->got !== 1) {
            throw new PlatformProblem("Somebody is creating a store in {$database} right now.", 'database');
        }
        try {
            return $this->build($slug, $name, $database, $hosts, $period, $owner, $expiredAccess);
        } finally {
            $platform->select('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** @return array{0: Merchant, 1: ?int} */
    private function build(string $slug, string $name, string $database, array $hosts, array $period, ?array $owner, string $expiredAccess): array
    {
        $existing = $owner === null;
        $this->check($slug, $name, $database, $hosts, $existing);

        $merchant = new Merchant([
            'name' => $name, 'slug' => $slug, 'db_database' => $database,
            'storage_key' => $existing ? null : $slug, 'expired_access' => $expiredAccess,
        ]);
        $connection = $this->connect($merchant);
        $provisioned = false;
        $ownerId = null;
        try {
            if ($owner) {
                $this->provisioner->provision($connection, $name);
                $provisioned = true;
                $ownerId = $this->provisioner->createOwner($connection, $owner['name'], $owner['email'], $owner['password']);
            }

            DB::connection('platform')->transaction(function () use ($merchant, $hosts, $period, $owner) {
                $merchant->save();
                $this->subscriptions->start($merchant, ...$period + ['reason' => 'Store added']);
                foreach ($hosts as $i => $host) {
                    $merchant->domains()->create(['host' => $host, 'type' => StoreDomains::type($host), 'is_primary' => $i === 0]);
                }
                $this->activity->record('store.created', $merchant, $merchant->name, new: [
                    'short_name' => $merchant->slug, 'domains' => $hosts, 'owner' => $owner['email'] ?? null,
                ]);
            });
        } catch (Throwable $e) {
            if ($provisioned) {
                $this->provisioner->rollback($connection);
            }
            if ($e instanceof PlatformProblem) {
                throw $e;
            }
            report($e);
            throw new PlatformProblem('The store was not created and nothing was saved: '.mb_substr($e->getMessage(), 0, 300));
        } finally {
            DB::purge($connection);
        }

        return [$merchant, $ownerId];
    }

    /** @return list<string> clean and without doubles */
    public static function hosts(array $hosts): array
    {
        return array_values(array_unique(array_filter(array_map([MerchantDomain::class, 'normalizeHost'], $hosts))));
    }

    private function connect(Merchant $merchant): string
    {
        return $this->merchants->registerConnection(self::CONNECTION, $merchant);
    }
}
