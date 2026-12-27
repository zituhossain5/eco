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
                if (DB::connection()->getDatabaseName() === RunForMerchantsTest::STORE_B_DB) {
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

    public function test_runs_command_once_per_active_merchant_on_its_own_database(): void
    {
        Merchant::create(['name' => 'Store C', 'slug' => 'store-c', 'db_database' => 'bilaigho_store_c_testing', 'status' => 'suspended']);

        $this->artisan('merchants:run', ['cmd' => 'test:record-db'])->assertExitCode(0);

        $this->assertSame([config('database.connections.mysql.database'), self::STORE_B_DB], self::$seen);
        $this->assertSame('mysql', DB::getDefaultConnection(), 'the .env connection is back after the run');
    }

    public function test_only_given_merchants_run(): void
    {
        $this->artisan('merchants:run', ['cmd' => 'test:record-db', '--merchant' => ['store-b']])->assertExitCode(0);

        $this->assertSame([self::STORE_B_DB], self::$seen);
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
