<?php

namespace Tests\Feature\Panel;

use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\StoreStatus;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** Owner's rule of 2026-12-29: system staff give the plan's normal length; anything else is for system admins. */
class StaffDatesTest extends TestCase
{
    use MakesSubscriptions, UsesPanel, UsesPlatformDatabase;

    /** Every way to choose dates that is not the plan's normal length. */
    private const OTHER = [
        ['ends' => 'trial', 'trial_days' => 14], ['ends' => 'never'],
        ['ends' => 'length', 'length_count' => 1, 'length_unit' => 'day'], ['ends' => 'date', 'ends_on' => '2027-02-01'],
    ];

    private Merchant $store;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
        $this->dhaka('2026-06-15 12:00');
        $this->store = Merchant::create(['name' => 'Tea Shop', 'slug' => 'tea', 'db_database' => 'tea_testing']);
        $this->plan = $this->plan(['orders.view'], ['length_count' => 6, 'length_unit' => 'month']);
        $this->period($this->store, '2026-01-01', '2026-06-30', ['plan_id' => $this->plan->id]);
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_a_new_store_gets_the_normal_length(): void
    {
        $this->asStaff()->get($this->panel('stores/create'))->assertOk()->assertSee('name="starts_on"', false)
            ->assertDontSee('Free trial')->assertDontSee('No end date')->assertDontSee('Until a date')->assertDontSee('Other length');
        $form = ['name' => 'N', 'slug' => 'shop-n', 'database' => 'no_such_database_testing', 'owner_name' => 'O', 'owner_email' => 'o@shop.test',
            'starts_on' => '2026-06-15', 'expired_access' => 'closed'];
        foreach (self::OTHER as $dates) {
            $this->post($this->panel('stores'), $form + $dates)->assertSessionHasErrors('ends');
        }
        // The normal length is fine: only the database is wrong now.
        $this->post($this->panel('stores'), $form + ['ends' => 'plan'])->assertSessionHasErrors('database')->assertSessionDoesntHaveErrors('ends');
    }

    public function test_an_added_period_has_the_normal_length(): void
    {
        $this->asStaff()->get($this->url('subscription'))->assertOk()->assertDontSee('Free trial')->assertDontSee('Empty means no end date');
        foreach (self::OTHER as $dates) {
            $this->post($this->url('periods'), $dates + ['starts_on' => '2026-07-01', 'reason' => 'Gift'])->assertSessionHasErrors('ends');
        }
        $this->assertSame(1, Subscription::count());

        $this->post($this->url('periods'), ['ends' => 'plan', 'starts_on' => '2026-07-01', 'reason' => 'Paid in cash'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-01', Subscription::latest('id')->first()->ends_on);
    }

    public function test_an_approved_payment_extends_by_the_normal_length(): void
    {
        $payment = app(PaymentDesk::class)->submit($this->store, 'bkash', 12000, 'AA11', 'owner@tea.test');
        $this->asStaff()->get($this->panel("payments/{$payment->id}"))->assertOk()->assertSee('Approve payment')->assertDontSee('By another length')->assertDontSee('Until a date');
        foreach (array_slice(self::OTHER, 2) as $dates) {
            $this->post($this->panel("payments/{$payment->id}/approve"), $dates)->assertSessionHasErrors('ends');
        }
        $this->assertSame('pending', SubscriptionPayment::sole()->status);

        $this->post($this->panel("payments/{$payment->id}/approve"), ['ends' => 'plan'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-30', StoreStatus::of($this->store)->coveredUntil);
    }

    public function test_correcting_dates_never_makes_a_period_longer_than_normal(): void
    {
        $this->asStaff();
        $fix = fn (array $changes) => $this->put($this->url('periods/'.$this->current()->id), $changes + ['starts_on' => '2026-01-01', 'ends_on' => '2026-06-30', 'grace_days' => 0, 'reason' => 'Typing mistake']);

        $fix(['ends_on' => ''])->assertSessionHasErrors('ends_on');
        $fix(['ends_on' => '2026-07-02'])->assertSessionHasErrors('ends_on');
        $fix(['starts_on' => '2025-01-01', 'ends_on' => '2026-07-01'])->assertSessionHasErrors('ends_on');
        $fix(['grace_days' => 1])->assertSessionHasErrors('grace_days');
        $this->assertSame(1, Subscription::count());

        $fix(['ends_on' => '2026-06-20'])->assertSessionHasNoErrors();
        $fix(['ends_on' => '2026-07-01'])->assertSessionHasNoErrors();
        $fix(['starts_on' => '2026-02-01', 'ends_on' => '2026-08-01'])->assertSessionHasNoErrors();
        $this->assertSame('2026-08-01', $this->current()->ends_on);
    }

    public function test_dates_a_system_admin_gave_can_stay_when_staff_correct_something_else(): void
    {
        $this->period($this->store, '2026-01-01', '2028-12-31', ['plan_id' => $this->plan->id, 'grace_days' => 10]);
        $this->asStaff()->put($this->url('periods/'.$this->current()->id), ['starts_on' => '2026-01-01', 'ends_on' => '2028-12-31', 'grace_days' => 5, 'reason' => 'Fewer extra days'])->assertSessionHasNoErrors();
        $this->assertSame(['2028-12-31', 5], [$this->current()->ends_on, $this->current()->grace_days]);
    }

    public function test_a_store_without_an_end_date_keeps_none_until_staff_give_a_normal_one(): void
    {
        $this->period($this->store, '2026-01-01', null, ['plan_id' => $this->plan->id]);
        $this->asStaff()->put($this->url('periods/'.$this->current()->id), ['starts_on' => '2026-01-01', 'ends_on' => '2030-01-01', 'grace_days' => 0, 'reason' => 'x'])->assertSessionHasErrors('ends_on');
        $this->put($this->url('periods/'.$this->current()->id), ['starts_on' => '2026-01-02', 'ends_on' => '', 'grace_days' => 0, 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->assertNull($this->current()->ends_on);
    }

    public function test_a_system_admin_chooses_freely(): void
    {
        $this->onPanel($this->systemUser())->get($this->panel('stores/create'))->assertSee('Free trial')->assertSee('No end date');
        $this->put($this->url('periods/'.$this->current()->id), ['starts_on' => '2026-01-01', 'ends_on' => '2027-06-30', 'grace_days' => 7, 'reason' => 'Agreed'])->assertSessionHasNoErrors();
        $this->post($this->url('periods'), ['ends' => 'trial', 'trial_days' => 14, 'starts_on' => '2027-07-01', 'reason' => 'Trial'])->assertSessionHasNoErrors();
        $this->post($this->url('periods'), ['ends' => 'never', 'starts_on' => '2027-08-01', 'reason' => 'Partner'])->assertSessionHasNoErrors();
        $this->assertNull(Subscription::latest('id')->first()->ends_on);
    }

    private function asStaff(): static
    {
        return $this->onPanel($this->systemUser('staff', ['platform.merchants.view', 'platform.merchants.manage', 'platform.subscriptions.manage', 'platform.payments.view', 'platform.payments.approve']));
    }

    private function current(): Subscription
    {
        return Subscription::latest('id')->firstOrFail();
    }

    private function url(string $path): string
    {
        return $this->panel("stores/{$this->store->id}/{$path}");
    }
}
