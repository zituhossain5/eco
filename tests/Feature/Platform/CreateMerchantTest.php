<?php

namespace Tests\Feature\Platform;

use App\Models\Platform\Merchant;
use App\Platform\StoreProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

class CreateMerchantTest extends TestCase
{
    use UsesPlatformDatabase;

    private const NEW_DB = 'bilaigho_newstore_testing';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatformDatabase();
        $this->ensureDatabase(self::NEW_DB);
        $this->emptyDatabase(self::NEW_DB);
        config(['platform.domain' => 'saas.test']);
    }

    protected function tearDown(): void
    {
        $this->emptyPlatformTables();
        $this->emptyDatabase(self::NEW_DB);
        parent::tearDown();
    }

    private function newStore(string $connection): \Illuminate\Database\Connection
    {
        config(["database.connections.{$connection}" => array_merge(
            config('database.connections.mysql'),
            ['database' => self::NEW_DB]
        )]);

        return DB::connection($connection);
    }

    public function test_new_store_gets_schema_and_starter_rows_only(): void
    {
        $this->artisan('merchant:create', [
            'slug' => 'shop-b',
            'name' => 'Shop B',
            '--database' => self::NEW_DB,
            '--domain' => ['Shop-B.saas.test', 'shopb.example.test'],
            '--admin-email' => 'owner@shop-b.test',
            '--admin-name' => 'Owner B',
            '--start' => '2027-01-10',
        ])->expectsQuestion('Password for the store admin (not shown)', 'Secret-Pass-123')
            ->assertExitCode(0);

        $period = Merchant::where('slug', 'shop-b')->sole()->subscriptions()->sole();
        $this->assertSame(['2027-01-10', '2028-01-10'], [$period->starts_on, $period->ends_on], 'one year unless told otherwise');

        $schemaTables = preg_match_all('/^CREATE TABLE /m', file_get_contents(database_path('schema/store-schema.sql')));
        $this->assertSame($schemaTables, $this->tableCount(self::NEW_DB));

        $store = $this->newStore('new_store_check');
        $this->assertSame(8, $store->table('divisions')->count());
        $this->assertSame(520, $store->table('thanas')->count());
        $this->assertSame(520, $store->table('upazilas')->count(), 'the upazilas view must exist');
        $this->assertGreaterThan(0, $store->table('order_statuses')->count());
        $this->assertEqualsCanonicalizing(\App\Access\PermissionCatalog::storeNames(), $store->table('permissions')->pluck('name')->all());
        $this->assertSame(['Accountant', 'Admin', 'Inventory Staff', 'Manager', 'Marketing', 'Order Processor'], $store->table('roles')->orderBy('name')->pluck('name')->all());
        foreach (['products', 'orders', 'customers', 'social_media'] as $empty) {
            $this->assertSame(0, $store->table($empty)->count(), "{$empty} must start empty");
        }
        $this->assertSame('Shop B', $store->table('general_settings')->value('name'));
        // The payment, courier and SMS settings pages read one row per gateway: blank, switched off, no credentials.
        $this->assertSame(['aamarpay', 'bkash', 'shurjopay', 'uddoktapay'], $store->table('payment_gateways')->orderBy('type')->pluck('type')->all());
        $this->assertSame(['pathao', 'redx', 'steadfast'], $store->table('courierapis')->orderBy('type')->pluck('type')->all());
        $this->assertSame(1, $store->table('sms_gateways')->count());
        foreach (\App\Platform\SecretColumns::COLUMNS as $table => $columns) {
            foreach ($store->table($table)->get() as $row) {
                foreach ($columns as $column) {
                    $this->assertNull($row->{$column} ?? null, "{$table}.{$column} must start blank");
                }
                $this->assertEquals(0, $row->status ?? 0, "{$table} must start switched off");
            }
        }

        // The storefront layout reads one contacts row; the store fills it in later.
        $this->assertSame(1, $store->table('contacts')->where('status', 1)->count());
        $this->assertSame('', $store->table('contacts')->value('phone'));

        $owner = $store->table('users')->first();
        $this->assertSame('owner@shop-b.test', $owner->email);
        $this->assertNotSame('Secret-Pass-123', $owner->password);
        $this->assertTrue(Hash::check('Secret-Pass-123', $owner->password));
        $adminRoleId = $store->table('roles')->where('name', 'Admin')->value('id');
        $this->assertTrue($store->table('model_has_roles')->where('model_id', $owner->id)->where('role_id', $adminRoleId)->exists());

        $merchant = Merchant::where('slug', 'shop-b')->firstOrFail();
        $this->assertSame('shop-b', $merchant->storage_key);
        $this->assertSame(self::NEW_DB, $merchant->db_database);
        $this->assertSame('shop-b.saas.test', $merchant->primaryHost());
        $this->assertSame(['shop-b.saas.test' => 'subdomain', 'shopb.example.test' => 'custom'],
            $merchant->domains()->orderBy('id')->pluck('type', 'host')->all());
    }

    public function test_wrong_subscription_options_stop_before_anything_is_made(): void
    {
        foreach ([['--start' => '10/01/2027'], ['--length' => 'soon'], ['--plan' => 'Nope'], ['--trial' => 'x'], ['--end' => '2020-01-01'], ['--no-end' => true, '--length' => '1 year']] as $bad) {
            $this->artisan('merchant:create', $bad + [
                'slug' => 'shop-e', 'name' => 'Shop E', '--database' => self::NEW_DB,
                '--domain' => ['shop-e.saas.test'], '--admin-email' => 'owner@shop-e.test',
            ])->assertExitCode(1);
        }
        $this->assertSame(0, Merchant::count());
        $this->assertSame(0, $this->tableCount(self::NEW_DB));
    }

    public function test_a_trial_store_and_one_without_an_end_date(): void
    {
        $existing = config('database.connections.mysql.database');
        foreach ([['--trial' => '14 days'], ['--no-end' => true]] as $i => $options) {
            $this->artisan('merchant:create', $options + [
                'slug' => "shop-{$i}", 'name' => 'Shop', '--database' => $existing, '--domain' => ["shop{$i}.example.test"], '--existing' => true,
            ])->assertExitCode(0);
            $periods[] = Merchant::sole()->subscriptions()->sole();
            $this->emptyPlatformTables();
        }

        $this->assertSame('trial', $periods[0]->kind);
        $this->assertSame(now('Asia/Dhaka')->addDays(14)->toDateString(), $periods[0]->ends_on);
        $this->assertNull($periods[1]->ends_on);
    }

    public function test_existing_database_is_registered_without_changes(): void
    {
        $existing = config('database.connections.mysql.database');
        $before = $this->databaseFingerprint($existing);
        $this->assertNotEmpty(array_filter($before), 'the existing database must hold some rows for this test to mean anything');

        $this->artisan('merchant:create', [
            'slug' => 'ecoearth',
            'name' => 'Eco Earth BD',
            '--database' => $existing,
            '--domain' => ['eco.example.test'],
            '--existing' => true,
        ])->assertExitCode(0);

        $this->assertSame($before, $this->databaseFingerprint($existing));
        $merchant = Merchant::where('slug', 'ecoearth')->firstOrFail();
        $this->assertNull($merchant->storage_key);
        $this->assertSame('eco.example.test', $merchant->primaryHost());
    }

    public function test_failed_provisioning_leaves_no_merchant_and_no_tables(): void
    {
        $dir = storage_path('framework/testing/broken-schema');
        @mkdir($dir, 0777, true);
        file_put_contents("{$dir}/schema.sql", "CREATE TABLE `first_ok` (`id` int NOT NULL);\nCREATE TABLE `broken` (this is not sql);\n");
        file_put_contents("{$dir}/starter.sql", '');
        $this->app->instance(StoreProvisioner::class, new StoreProvisioner("{$dir}/schema.sql", "{$dir}/starter.sql"));

        $this->artisan('merchant:create', [
            'slug' => 'shop-c',
            'name' => 'Shop C',
            '--database' => self::NEW_DB,
            '--domain' => ['shop-c.saas.test'],
            '--admin-email' => 'owner@shop-c.test',
        ])->expectsQuestion('Password for the store admin (not shown)', 'Secret-Pass-123')
            ->assertExitCode(1);

        $this->assertFalse(Merchant::where('slug', 'shop-c')->exists());
        $this->assertSame(0, $this->tableCount(self::NEW_DB));
    }

    public function test_refuses_non_empty_database_without_existing(): void
    {
        $existing = config('database.connections.mysql.database');
        $before = $this->databaseFingerprint($existing);

        $this->artisan('merchant:create', [
            'slug' => 'shop-d',
            'name' => 'Shop D',
            '--database' => $existing,
            '--domain' => ['shop-d.saas.test'],
            '--admin-email' => 'owner@shop-d.test',
        ])->assertExitCode(1);

        $this->assertFalse(Merchant::where('slug', 'shop-d')->exists());
        $this->assertSame($before, $this->databaseFingerprint($existing));
    }
}
