<?php

namespace Tests\Feature\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantDomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformTablesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
            '--force' => true,
        ]);
        DB::connection('platform')->table('merchant_domains')->delete();
        DB::connection('platform')->table('merchants')->delete();
    }

    protected function tearDown(): void
    {
        DB::connection('platform')->table('merchant_domains')->delete();
        DB::connection('platform')->table('merchants')->delete();

        parent::tearDown();
    }

    public function test_merchant_db_password_is_stored_encrypted(): void
    {
        $merchant = Merchant::create([
            'name' => 'Shop A',
            'slug' => 'shop-a',
            'db_database' => 'shop_a',
            'db_password' => 'plain-secret',
        ]);

        $raw = DB::connection('platform')->table('merchants')->where('id', $merchant->id)->value('db_password');

        $this->assertNotSame('plain-secret', $raw);
        $this->assertStringNotContainsString('plain-secret', (string) $raw);
        $this->assertSame('plain-secret', $merchant->fresh()->db_password);
        $this->assertSame('active', $merchant->fresh()->status);
    }

    public function test_host_is_unique_and_normalized(): void
    {
        $this->assertSame('eco.localhost', MerchantDomain::normalizeHost('ECO.localhost.:8080'));
        $this->assertSame('eco.localhost', MerchantDomain::normalizeHost(' eco.localhost '));

        $merchant = Merchant::create(['name' => 'Shop A', 'slug' => 'shop-a', 'db_database' => 'shop_a']);
        $merchant->domains()->create(['host' => 'Shop-A.Example.test', 'type' => 'custom', 'is_primary' => true]);

        $this->assertSame('shop-a.example.test', $merchant->fresh()->primaryHost());

        $this->expectException(UniqueConstraintViolationException::class);
        $merchant->domains()->create(['host' => 'shop-a.example.test', 'type' => 'custom', 'is_primary' => false]);
    }
}
