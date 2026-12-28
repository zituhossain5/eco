<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\Platform\Merchant;
use App\Models\Product;
use App\Models\Productimage;
use App\Models\User;
use App\Platform\MerchantContext;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Two stores on the platform, for isolation tests:
 *  - store A: a.saas.test → bilaigho_web_testing (the usual test database)
 *  - store B: b.saas.test → bilaigho_store_b_testing (same schema, built once per run; a parallel
 *    run names its own with STORE_B_TEST_DB)
 * The platform is switched on with platform.domain = saas.test. Every store
 * connection runs inside a transaction that is rolled back after the test.
 */
trait UsesTwoStores
{
    use UsesPlatformDatabase;

    protected Merchant $storeA;

    protected Merchant $storeB;

    /** @var string[] connections with an open test transaction */
    private array $transacting = [];

    private static bool $storeBReady = false;

    public static function storeBDatabase(): string
    {
        return env('STORE_B_TEST_DB') ?: 'bilaigho_store_b_testing';
    }

    protected function setUpTwoStores(): void
    {
        $this->setUpPlatformDatabase();
        $this->buildStoreB();

        config(['platform.enabled' => true, 'platform.domain' => 'saas.test']);

        $this->storeA = Merchant::create(['name' => 'Store A', 'slug' => 'store-a', 'db_database' => config('database.connections.mysql.database'), 'storage_key' => 'store-a']);
        $this->storeA->domains()->create(['host' => 'a.saas.test', 'type' => 'subdomain', 'is_primary' => true]);
        $this->storeB = Merchant::create(['name' => 'Store B', 'slug' => 'store-b', 'db_database' => self::storeBDatabase(), 'storage_key' => 'store-b']);
        $this->storeB->domains()->create(['host' => 'b.saas.test', 'type' => 'subdomain', 'is_primary' => true]);

        // Both open, without a plan or an end date; subscription tests set their own (MakesSubscriptions).
        foreach ([$this->storeA, $this->storeB] as $store) {
            $store->subscriptions()->create(['starts_on' => '2020-01-01']);
        }

        $context = $this->app->make(MerchantContext::class);
        // "mysql" and store A's connection open the same database in two transactions, so
        // each gets its own contacts id (that table has no auto-increment) to avoid a lock wait.
        $connections = [
            'mysql' => ['Env Store', 990001],
            $context->connectionFor($this->storeA) => ['Store A', 990002],
            $context->connectionFor($this->storeB) => ['Store B', 990003],
        ];
        foreach ($connections as $connection => [$storeName, $contactId]) {
            DB::connection($connection)->beginTransaction();
            $this->transacting[] = $connection;
            // Every real store has its settings and contacts rows (StoreProvisioner creates them); pages need them.
            DB::connection($connection)->table('general_settings')->insert([
                'name' => $storeName, 'white_logo' => '', 'dark_logo' => '', 'favicon' => '', 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::connection($connection)->table('contacts')->insert([
                'id' => $contactId, 'phone' => '', 'email' => '', 'address' => '', 'status' => 1,
            ]);
        }
    }

    protected function tearDownTwoStores(): void
    {
        $this->app->make(MerchantContext::class)->forget();
        foreach ($this->transacting as $connection) {
            DB::connection($connection)->rollBack();
        }
        foreach ([$this->storeA->id, $this->storeB->id] as $id) {
            File::deleteDirectory(storage_path("framework/cache/data/merchants/{$id}"));
            File::deleteDirectory(storage_path("framework/sessions/merchants/{$id}"));
            File::delete(storage_path("app/sitemaps/{$id}.xml"));
        }
        $this->emptyPlatformTables();
    }

    /** Runs $callback with the app pointed at store 'a' or 'b' (as a command would be). */
    protected function onStore(string $store, Closure $callback): mixed
    {
        $context = $this->app->make(MerchantContext::class);
        $context->activate($store === 'a' ? $this->storeA : $this->storeB);

        return $callback();
    }

    /** Logs $user in on one store's admin guard, the way a request to that store would see it. */
    protected function actingAsAt(string $store, Authenticatable $user): static
    {
        $this->onStore($store, fn () => null);

        return $this->actingAs($user, 'admin');
    }

    /** A visible product (with category and image) in the current store. */
    protected function makeProduct(string $name, string $slug = 'same-slug', string $code = 'SKU-1'): Product
    {
        $category = Category::create(['name' => 'Tea', 'slug' => 'tea-'.Str::lower(Str::random(6)), 'parent_id' => 0, 'status' => 1]);
        $product = Product::create([
            'name' => $name, 'slug' => $slug, 'category_id' => $category->id, 'product_code' => $code,
            'purchase_price' => 10, 'new_price' => 20, 'stock' => 5, 'status' => 1, 'approval_status' => 'approved',
        ]);
        Productimage::create(['product_id' => $product->id, 'image' => 'public/uploads/product/test-image.jpg', 'image_alt' => $name]);

        return $product;
    }

    protected function makeAdmin(string $email): User
    {
        $admin = User::create(['name' => 'Admin', 'email' => $email, 'password' => bcrypt('secret-pass'), 'status' => 1]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));

        return $admin;
    }

    private function buildStoreB(): void
    {
        $this->ensureDatabase(self::storeBDatabase());
        $source = config('database.connections.mysql.database');
        // Creating ~130 tables takes minutes on some machines: rebuild only when the
        // column definitions show store B is missing or out of date.
        if (self::$storeBReady || $this->schemaFingerprint(self::storeBDatabase()) === $this->schemaFingerprint($source)) {
            self::$storeBReady = true;

            return;
        }

        $this->emptyDatabase(self::storeBDatabase());
        $platform = DB::connection('platform');
        $objects = $platform->select('SELECT TABLE_NAME AS name, TABLE_TYPE AS type FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$source]);
        foreach ($objects as $object) {
            if ($object->type === 'BASE TABLE') {
                $platform->statement("CREATE TABLE `".self::storeBDatabase()."`.`{$object->name}` LIKE `{$source}`.`{$object->name}`");
            }
        }
        foreach ($objects as $object) {
            if ($object->type === 'VIEW') {
                $create = (array) $platform->selectOne("SHOW CREATE VIEW `{$source}`.`{$object->name}`");
                $sql = preg_replace('/^CREATE .*? VIEW (?:`[^`]+`\.)?`[^`]+`/', 'CREATE SQL SECURITY INVOKER VIEW `'.self::storeBDatabase()."`.`{$object->name}`", $create['Create View']);
                $platform->statement(str_replace("`{$source}`.", '`'.self::storeBDatabase().'`.', $sql));
            }
        }
        self::$storeBReady = true;
    }
}
