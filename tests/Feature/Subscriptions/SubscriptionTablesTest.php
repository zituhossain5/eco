<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPayment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

class SubscriptionTablesTest extends TestCase
{
    use MakesSubscriptions, UsesPlatformDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatformDatabase();
        $this->merchant = Merchant::create(['name' => 'Shop', 'slug' => 'shop', 'db_database' => 'shop_testing']);
    }

    protected function tearDown(): void
    {
        $this->emptyPlatformTables();
        parent::tearDown();
    }

    public function test_a_store_from_before_subscriptions_gets_one_period_without_an_end(): void
    {
        $migration = require database_path('migrations/platform/2026_12_28_000001_create_subscription_tables.php');
        $migration->openExistingStores();
        $migration->openExistingStores();

        $period = Subscription::where('merchant_id', $this->merchant->id)->sole();
        $this->assertNull($period->ends_on);
        $this->assertNull($period->plan_id);
        $this->assertLessThanOrEqual(now('Asia/Dhaka')->toDateString(), $period->starts_on);
        $this->assertNotSame('', (string) $period->reason);
        $this->assertSame('closed', $this->merchant->fresh()->expired_access);
    }

    public function test_a_transaction_id_can_be_used_once_per_method(): void
    {
        $pay = fn (string $method, ?string $id) => SubscriptionPayment::create([
            'merchant_id' => $this->merchant->id, 'method' => $method, 'amount' => 100, 'transaction_id' => $id,
        ]);
        $pay('bkash', 'TX1');
        $pay('nagad', 'TX1');
        $pay('cash', null);
        $pay('cash', null);

        $this->expectException(UniqueConstraintViolationException::class);
        $pay('bkash', 'tx1');
    }

    public function test_a_period_can_be_replaced_once_and_history_is_not_deleted_with_the_store(): void
    {
        $old = $this->period($this->merchant, '2026-01-01', '2026-12-31');
        $this->addPeriod($this->merchant, '2026-01-01', '2026-11-30', ['replaces_id' => $old->id]);
        try {
            $this->addPeriod($this->merchant, '2026-01-01', '2026-10-31', ['replaces_id' => $old->id]);
            $this->fail('A second replacement was saved.');
        } catch (UniqueConstraintViolationException) {
        }

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::connection('platform')->table('merchants')->where('id', $this->merchant->id)->delete();
    }
}
