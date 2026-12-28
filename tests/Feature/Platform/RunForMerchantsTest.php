<?php

namespace Tests\Feature\Platform;

use App\Models\Platform\Merchant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

class RunForMerchantsTest extends TestCase
{
    use UsesTwoStores;

    public static array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        self::$seen = [];

        $kernel = $this->app->make(\Illuminate\Contracts\Console\Kernel::class);
        $kernel->registerCommand(new class extends Command {
            protected $signature = 'test:record-db';

            public function handle(): int
            {
                RunForMerchantsTest::$seen[] = DB::connection()->getDatabaseName();

                return self::SUCCESS;
            }
        });
        $kernel->registerCommand(new class extends Command {
            protected $signature = 'test:fail-on-b';

            public function handle(): int
            {
                if (DB::connection()->getDatabaseName() === RunForMerchantsTest::storeBDatabase()) {
                    throw new \RuntimeException('B is broken');
                }
                RunForMerchantsTest::$seen[] = DB::connection()->getDatabaseName();

                return self::SUCCESS;
            }
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    /** Database updates and courier statuses must reach locked stores too; other jobs pause there (--open). */
    public function test_open_leaves_out_locked_stores_and_without_it_every_store_runs(): void
    {
        $this->storeB->update(['status' => 'suspended']);
        $this->storeA->subscriptions()->delete();
        $this->storeA->subscriptions()->create(['starts_on' => '2020-01-01', 'ends_on' => '2020-12-31']);

        $this->artisan('merchants:run', ['cmd' => 'test:record-db', '--open' => true])->assertExitCode(0);
        $this->assertSame([], self::$seen);

        $this->artisan('merchants:run', ['cmd' => 'test:record-db'])->assertExitCode(0);
        $this->assertCount(2, self::$seen);
    }

    public function test_runs_command_once_per_merchant_on_its_own_database(): void
    {
        $this->artisan('merchants:run', ['cmd' => 'test:record-db'])->assertExitCode(0);

        $this->assertSame([config('database.connections.mysql.database'), self::storeBDatabase()], self::$seen);
        $this->assertSame('mysql', DB::getDefaultConnection(), 'the .env connection is back after the run');
    }

    public function test_only_given_merchants_run(): void
    {
        $this->artisan('merchants:run', ['cmd' => 'test:record-db', '--merchant' => ['store-b']])->assertExitCode(0);

        $this->assertSame([self::storeBDatabase()], self::$seen);
    }

    public function test_failure_in_one_store_continues_others(): void
    {
        Merchant::create(['name' => 'Store D', 'slug' => 'store-d', 'db_database' => config('database.connections.mysql.database')]);

        $this->artisan('merchants:run', ['cmd' => 'test:fail-on-b'])
            ->expectsOutputToContain('store-b: failed (B is broken)')
            ->expectsOutputToContain('store-d: ok')
            ->assertExitCode(1);

        $this->assertCount(2, self::$seen, 'store-a and store-d still ran');
    }

    public function test_disabled_platform_runs_once_on_env_database(): void
    {
        config(['platform.enabled' => false]);

        $this->artisan('merchants:run', ['cmd' => 'test:record-db'])->assertExitCode(0);

        $this->assertSame([config('database.connections.mysql.database')], self::$seen);
    }

    public function test_the_output_of_the_command_is_shown_for_each_store(): void
    {
        $shown = new \Symfony\Component\Console\Output\BufferedOutput;
        \Illuminate\Support\Facades\Artisan::call('merchants:run', ['cmd' => 'migrate:status', '--merchant' => ['store-a']], $shown);

        $this->assertStringContainsString('convert_staff_permissions', $shown->fetch());
    }
}
