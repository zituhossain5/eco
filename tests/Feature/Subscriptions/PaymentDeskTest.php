<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use App\Subscriptions\SubscriptionProblem;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** Prompt §4 "Renewal" and §8 tests 10 and 11. */
class PaymentDeskTest extends TestCase
{
    use MakesSubscriptions, UsesPlatformDatabase;

    private Merchant $merchant;

    private PaymentDesk $desk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatformDatabase();
        $this->merchant = Merchant::create(['name' => 'Shop', 'slug' => 'shop', 'db_database' => 'shop_testing']);
        $this->desk = $this->app->make(PaymentDesk::class);
        $this->period($this->merchant, '2026-01-01', '2026-06-30');
    }

    protected function tearDown(): void
    {
        $this->emptyPlatformTables();
        parent::tearDown();
    }

    public function test_sending_a_payment_does_not_unlock_and_approving_does(): void
    {
        $this->dhaka('2026-07-10 10:00');
        $payment = $this->desk->submit($this->merchant, 'bkash', 12000, 'TX1', 'owner@shop.test');
        $this->assertSame(['pending', 'owner@shop.test'], [$payment->status, $payment->submitted_by]);
        $this->assertSame(StoreState::Expired, $this->state());

        $this->dhaka('2026-07-12 10:00');
        $approved = $this->desk->approve($payment);

        $this->assertSame('approved', $approved->status);
        $this->assertNotNull($approved->decided_at);
        $this->assertSame(['2026-07-12', '2027-07-12'], [$approved->subscription->starts_on, $approved->subscription->ends_on]);
        $this->assertSame(StoreState::Active, $this->state());
    }

    public function test_approving_twice_extends_once(): void
    {
        $this->dhaka('2026-06-01 10:00');
        $payment = $this->desk->submit($this->merchant, 'bkash', 12000, 'TX1', 'owner@shop.test');
        $stale = SubscriptionPayment::find($payment->id);

        $first = $this->desk->approve($payment);
        $second = $this->desk->approve($stale);

        $this->assertSame($first->subscription_id, $second->subscription_id);
        $this->assertSame(2, Subscription::count());
        $this->assertSame('2026-07-01', $first->subscription->starts_on);
    }

    public function test_a_payment_does_not_lift_a_suspension(): void
    {
        $this->dhaka('2026-06-01 10:00');
        $this->app->make(SubscriptionManager::class)->suspend($this->merchant, 'Complaints');

        $this->desk->record($this->merchant, 'cash', 12000, null);

        $this->assertSame(StoreState::Suspended, $this->state());
        $this->assertSame('2027-06-30', StoreStatus::of($this->merchant->fresh())->coveredUntil);
    }

    public function test_a_used_transaction_id_is_refused_for_the_same_method(): void
    {
        $this->desk->submit($this->merchant, 'bkash', 100, 'AB 12c', 'owner@shop.test');
        $this->assertSame('AB12C', SubscriptionPayment::sole()->transaction_id);

        foreach (['ab12c', ' AB12C '] as $again) {
            try {
                $this->desk->submit($this->merchant, 'bkash', 100, $again, 'owner@shop.test');
                $this->fail('Accepted twice');
            } catch (SubscriptionProblem $problem) {
                $this->assertStringContainsString('already been used', $problem->getMessage());
            }
        }
        $this->desk->submit($this->merchant, 'nagad', 100, 'AB12C', 'owner@shop.test');
        $this->assertSame(2, SubscriptionPayment::count());
    }

    public function test_only_cash_goes_without_a_transaction_id_and_the_amount_is_positive(): void
    {
        foreach ([['bkash', 100, null], ['bkash', 100, ' '], ['cash', 0, null], ['paypal', 100, 'X1']] as $bad) {
            try {
                $this->desk->submit($this->merchant, $bad[0], $bad[1], $bad[2], 'owner@shop.test');
                $this->fail(json_encode($bad));
            } catch (SubscriptionProblem) {
            }
        }
        $this->assertSame(0, SubscriptionPayment::count());
        $this->desk->submit($this->merchant, 'cash', 100, null, 'owner@shop.test');
        $this->desk->submit($this->merchant, 'cash', 100, '', 'owner@shop.test');
        $this->assertSame(2, SubscriptionPayment::count());
    }

    public function test_rejecting_needs_a_note_and_a_wrong_rejection_can_still_be_approved(): void
    {
        $this->dhaka('2026-07-10 10:00');
        $payment = $this->desk->submit($this->merchant, 'nagad', 12000, 'N1', 'owner@shop.test');
        try {
            $this->desk->reject($payment, '');
            $this->fail('No note');
        } catch (SubscriptionProblem) {
        }

        $rejected = $this->desk->reject($payment, 'Not received');
        $this->assertSame(['rejected', 'Not received', null], [$rejected->status, $rejected->decision_note, $rejected->subscription_id]);
        $this->assertSame(StoreState::Expired, $this->state());

        $this->assertSame('approved', $this->desk->approve($rejected)->status);
        $this->assertSame(StoreState::Active, $this->state());

        // Money that already bought a period cannot be rejected afterwards.
        $this->expectException(SubscriptionProblem::class);
        $this->desk->reject($rejected, 'Changed my mind');
    }

    public function test_the_system_admin_can_choose_other_dates_and_another_plan_when_approving(): void
    {
        $this->dhaka('2026-07-10 10:00');
        $plan = $this->plan();
        $payment = $this->desk->submit($this->merchant, 'bkash', 5000, 'TX9', 'owner@shop.test');

        $period = $this->desk->approve($payment, startsOn: '2026-07-01', length: '2026-12-31', plan: $plan)->subscription;

        $this->assertSame(['2026-07-01', '2026-12-31', $plan->id, '5000.00'], [$period->starts_on, $period->ends_on, $period->plan_id, $period->price]);
    }

    public function test_a_failed_extension_leaves_the_payment_waiting(): void
    {
        $this->period($this->merchant, '2026-01-01', null);
        $payment = $this->desk->submit($this->merchant, 'bkash', 5000, 'TX9', 'owner@shop.test');

        try {
            $this->desk->approve($payment);
            $this->fail('A store without an end date was renewed.');
        } catch (SubscriptionProblem) {
        }
        $this->assertSame(['pending', null], [$payment->fresh()->status, $payment->fresh()->decided_at]);
        $this->assertSame(1, Subscription::count());
    }

    private function state(): StoreState
    {
        return StoreStatus::of($this->merchant->fresh())->state;
    }
}
