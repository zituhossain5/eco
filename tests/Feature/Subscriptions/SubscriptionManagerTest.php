<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use App\Subscriptions\Length;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use App\Subscriptions\SubscriptionProblem;
use Closure;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

class SubscriptionManagerTest extends TestCase
{
    use MakesSubscriptions, UsesPlatformDatabase;

    private Merchant $merchant;

    private SubscriptionManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatformDatabase();
        $this->merchant = Merchant::create(['name' => 'Shop', 'slug' => 'shop', 'db_database' => 'shop_testing']);
        $this->manager = $this->app->make(SubscriptionManager::class);
    }

    protected function tearDown(): void
    {
        $this->emptyPlatformTables();
        parent::tearDown();
    }

    public function test_a_first_year_from_the_launch_date(): void
    {
        $this->dhaka('2026-12-27 10:00');
        $period = $this->manager->start($this->merchant, '2026-12-27', new Length(1, 'year'), reason: 'Launch');

        $this->assertSame(['2026-12-27', '2027-12-27'], [$period->starts_on, $period->ends_on]);
        $this->assertSame(StoreState::Active, $this->state());
    }

    public function test_a_period_can_have_no_end_or_its_own_end_date(): void
    {
        $this->dhaka('2026-12-27 10:00');
        $this->assertSame('2027-02-10', $this->manager->start($this->merchant, '2026-12-27', '2027-02-10', reason: 'Short')->ends_on);

        Subscription::query()->delete();
        $this->assertNull($this->manager->start($this->merchant, '2026-12-27', null, reason: 'Partner')->ends_on);
    }

    public function test_early_renewal_continues_from_the_current_end_date(): void
    {
        $plan = $this->plan();
        $this->period($this->merchant, '2026-12-27', '2027-12-27', ['plan_id' => $plan->id, 'grace_days' => 5]);
        $this->dhaka('2027-12-01 10:00');

        $period = $this->manager->renew($this->merchant);

        $this->assertSame(['2027-12-28', '2028-12-27'], [$period->starts_on, $period->ends_on]);
        $this->assertSame([$plan->id, 5, '12000.00', 'paid'], [$period->plan_id, $period->grace_days, $period->price, $period->kind]);

        // On the last day it is still early.
        $this->dhaka('2028-12-27 23:59:59');
        $this->assertSame('2028-12-28', $this->manager->renew($this->merchant)->starts_on);
    }

    public function test_renewal_during_the_extra_days_also_continues_from_the_end_date(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-06-30', ['grace_days' => 7]);
        $this->dhaka('2026-07-03 10:00');

        $this->assertSame('2026-07-01', $this->manager->renew($this->merchant)->starts_on);
    }

    public function test_late_renewal_starts_on_the_day_it_is_done(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-06-30');
        $this->dhaka('2026-07-01 00:00:00');
        $this->assertSame(StoreState::Expired, $this->state());

        $period = $this->manager->renew($this->merchant);

        $this->assertSame(['2026-07-01', '2027-07-01'], [$period->starts_on, $period->ends_on]);
        $this->assertSame(StoreState::Active, $this->state());
    }

    public function test_renewal_uses_the_plan_length_and_leap_years_stay_a_year(): void
    {
        $plan = $this->plan([], ['length_count' => 1, 'length_unit' => 'month', 'price' => 900]);
        $this->period($this->merchant, '2026-01-01', '2026-01-31');
        $this->dhaka('2026-01-20 10:00');
        $period = $this->manager->renew($this->merchant, plan: $plan);
        $this->assertSame(['2026-02-01', '2026-02-28', '900.00'], [$period->starts_on, $period->ends_on, $period->price]);

        $this->assertSame('2029-02-28', (new Length(1, 'year'))->after('2028-02-29'));
        $this->assertSame('6 months', (string) Length::parse(' 6 M '));
        $this->assertSame('1 year', (string) Length::parse('1y'));
        $this->assertNull(Length::parse('0 days'));
        $this->assertNull(Length::parse('soon'));
    }

    public function test_renewal_after_a_gap_period_goes_after_the_last_one(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-06-30');
        $this->addPeriod($this->merchant, '2026-07-01', '2027-06-30');
        $this->dhaka('2026-06-15 10:00');

        $this->assertSame('2027-07-01', $this->manager->renew($this->merchant)->starts_on);
    }

    public function test_a_store_without_an_end_date_cannot_be_renewed(): void
    {
        $this->period($this->merchant, '2026-01-01', null);

        $this->assertProblem('no end date', fn () => $this->manager->renew($this->merchant));
    }

    public function test_periods_may_not_overlap_or_end_before_they_start(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-12-31');

        $this->assertProblem('overlap', fn () => $this->manager->start($this->merchant, '2026-12-31', '2027-12-31', reason: 'x'));
        $this->assertProblem('overlap', fn () => $this->manager->start($this->merchant, '2025-01-01', null, reason: 'x'));
        $this->assertProblem('before', fn () => $this->manager->start($this->merchant, '2027-02-01', '2027-01-01', reason: 'x'));
        $this->assertProblem('date', fn () => $this->manager->start($this->merchant, '2027-02-31', '2027-12-01', reason: 'x'));
        $this->assertSame(1, Subscription::count());
    }

    public function test_a_correction_keeps_the_old_row_and_needs_a_reason(): void
    {
        $this->dhaka('2026-03-01 10:00');
        $old = $this->period($this->merchant, '2026-01-01', '2026-12-31', ['grace_days' => 2]);

        $this->assertProblem('reason', fn () => $this->manager->correct($old, ['ends_on' => '2026-02-28'], ' '));
        $new = $this->manager->correct($old, ['ends_on' => '2026-02-28', 'grace_days' => 0], 'Wrong year');

        $this->assertSame('2026-12-31', $old->fresh()->ends_on);
        $this->assertSame([$old->id, '2026-01-01', '2026-02-28', 'Wrong year', 'extension'], [$new->replaces_id, $new->starts_on, $new->ends_on, $new->reason, $new->kind]);
        $this->assertSame(StoreState::Expired, $this->state());
        $this->assertProblem('already been replaced', fn () => $this->manager->correct($old, ['ends_on' => null], 'Again'));
    }

    public function test_free_and_changed_periods_need_a_reason(): void
    {
        $this->assertProblem('reason', fn () => $this->manager->start($this->merchant, '2026-01-01', new Length(14, 'day'), kind: 'trial'));
    }

    public function test_a_saved_period_cannot_be_edited(): void
    {
        $this->expectException(\LogicException::class);
        $this->period($this->merchant, '2026-01-01', '2026-12-31')->update(['ends_on' => '2030-01-01']);
    }

    public function test_suspending_and_lifting_leave_the_dates_alone(): void
    {
        $this->dhaka('2026-03-01 10:00');
        $this->period($this->merchant, '2026-01-01', '2026-12-31');

        $this->assertProblem('reason', fn () => $this->manager->suspend($this->merchant, ''));
        $this->manager->suspend($this->merchant, 'Fake products');
        $merchant = $this->merchant->fresh();
        $this->assertSame(['suspended', 'Fake products'], [$merchant->status, $merchant->suspend_reason]);
        $this->assertNotNull($merchant->suspended_at);

        $this->manager->renew($merchant);
        $this->assertSame(StoreState::Suspended, $this->state());

        $this->manager->reactivate($merchant);
        $this->assertSame(StoreState::Active, $this->state());
        $this->assertNull($this->merchant->fresh()->suspend_reason);
        $this->assertSame(2, Subscription::count());
    }

    private function state(): StoreState
    {
        return StoreStatus::of($this->merchant->fresh())->state;
    }

    private function assertProblem(string $text, Closure $action): void
    {
        try {
            $action();
        } catch (SubscriptionProblem $problem) {
            $this->assertStringContainsString($text, $problem->getMessage());

            return;
        }
        $this->fail("Expected a problem about \"{$text}\".");
    }
}
