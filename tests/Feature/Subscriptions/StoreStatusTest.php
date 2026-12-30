<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Platform\Merchant;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** The state of a store from its dates alone (prompt §4, §8 tests 7 and 9). */
class StoreStatusTest extends TestCase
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

    public function test_open_until_the_last_second_of_the_end_date_in_dhaka(): void
    {
        $this->period($this->merchant, '2026-12-27', '2027-12-27');

        foreach (['Asia/Dhaka', 'UTC', 'America/New_York'] as $serverZone) {
            date_default_timezone_set($serverZone);
            try {
                $this->assertState(StoreState::Active, '2027-12-27 23:59:59');
                $this->assertState(StoreState::Expired, '2027-12-28 00:00:00');
                $this->assertState(StoreState::Scheduled, '2026-12-26 23:59:59');
                $this->assertState(StoreState::Active, '2026-12-27 00:00:00');
            } finally {
                date_default_timezone_set('Asia/Dhaka');
            }
        }
        $this->assertTrue($this->at('2027-12-28 00:00:00')->isLocked());
        $this->assertTrue($this->at('2026-12-26 23:59:59')->isLocked());
        $this->assertFalse($this->at('2027-12-27 23:59:59')->isLocked());
    }

    public function test_grace_days_keep_the_store_open_and_then_lock_it(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-06-10', ['grace_days' => 3]);

        $this->assertState(StoreState::Active, '2026-06-10 23:59:59');
        $this->assertState(StoreState::Grace, '2026-06-11 00:00:00');
        $this->assertFalse($this->at('2026-06-13 23:59:59')->isLocked());
        $this->assertSame('2026-06-13', $this->at('2026-06-11 00:00:00')->lastOpenDay());
        $this->assertState(StoreState::Expired, '2026-06-14 00:00:00');
    }

    public function test_suspended_wins_over_the_dates(): void
    {
        $this->period($this->merchant, '2026-01-01', null);
        $this->merchant->update(['status' => 'suspended']);

        $status = $this->at('2026-02-01 12:00');
        $this->assertSame(StoreState::Suspended, $status->state);
        $this->assertTrue($status->isLocked());
    }

    public function test_a_store_without_any_period_is_locked(): void
    {
        $status = $this->at('2026-02-01 12:00');

        $this->assertSame(StoreState::Expired, $status->state);
        $this->assertNull($status->period);
        $this->assertNull($status->daysLeft());
    }

    public function test_no_end_date_never_expires(): void
    {
        $this->period($this->merchant, '2026-01-01', null);

        $status = $this->at('2099-01-01 00:00');
        $this->assertSame(StoreState::Active, $status->state);
        $this->assertNull($status->daysLeft());
        $this->assertFalse($status->isExpiringSoon());
    }

    public function test_a_replaced_period_no_longer_counts(): void
    {
        $old = $this->period($this->merchant, '2026-01-01', '2026-12-31');
        $new = $this->addPeriod($this->merchant, '2026-01-01', '2026-03-31', ['replaces_id' => $old->id]);

        $this->assertSame($new->id, $this->at('2026-03-31 12:00')->period->id);
        $this->assertState(StoreState::Expired, '2026-04-01 00:00');
    }

    public function test_periods_that_follow_each_other_count_as_one_end_date(): void
    {
        $first = $this->period($this->merchant, '2026-01-01', '2026-12-31');
        $second = $this->addPeriod($this->merchant, '2027-01-01', '2027-12-31');
        $this->addPeriod($this->merchant, '2028-06-01', '2028-12-31'); // a gap before it

        $status = $this->at('2026-12-30 09:00');
        $this->assertSame($first->id, $status->period->id);
        $this->assertSame('2027-12-31', $status->coveredUntil);
        $this->assertSame(366, $status->daysLeft());
        $this->assertFalse($status->isExpiringSoon());
        $this->assertSame($second->id, $this->at('2027-01-01 00:00')->period->id);

        // In the gap the store is closed and knows when it opens again.
        $gap = $this->at('2028-02-01 00:00');
        $this->assertSame(StoreState::Expired, $gap->state);
        $this->assertSame('2028-06-01', $gap->nextStart);
    }

    public function test_days_left_and_the_expiring_soon_label(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-06-30');

        $this->assertSame(31, $this->at('2026-05-30 08:00')->daysLeft());
        $this->assertFalse($this->at('2026-05-30 08:00')->isExpiringSoon());
        $this->assertTrue($this->at('2026-05-31 08:00')->isExpiringSoon());
        $this->assertSame(0, $this->at('2026-06-30 23:00')->daysLeft());
        $this->assertFalse($this->at('2026-07-01 00:00')->isExpiringSoon());
    }

    public function test_view_only_is_for_expired_stores_that_have_the_setting(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-06-30');
        $this->assertFalse($this->at('2026-07-01 00:00')->isViewOnly());

        $this->merchant->update(['expired_access' => 'view_only']);
        $this->assertTrue($this->at('2026-07-01 00:00')->isViewOnly());
        $this->assertTrue($this->at('2026-07-01 00:00')->isLocked());
        $this->assertFalse($this->at('2026-06-30 12:00')->isViewOnly());
        $this->assertFalse($this->at('2025-12-31 12:00')->isViewOnly());

        $this->merchant->update(['status' => 'suspended']);
        $this->assertFalse($this->at('2026-07-01 00:00')->isViewOnly());
    }

    private function at(string $dhakaTime): StoreStatus
    {
        return StoreStatus::of($this->merchant->fresh(), Carbon::parse($dhakaTime, 'Asia/Dhaka')->utc());
    }

    private function assertState(StoreState $state, string $dhakaTime): void
    {
        $this->assertSame($state, $this->at($dhakaTime)->state, $dhakaTime);
    }
}
