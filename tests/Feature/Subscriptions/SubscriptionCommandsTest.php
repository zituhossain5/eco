<?php

namespace Tests\Feature\Subscriptions;

use App\Access\PermissionCatalog;
use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** The commands that run subscriptions until the system admin panel exists (Phase 4). */
class SubscriptionCommandsTest extends TestCase
{
    use MakesSubscriptions, UsesPlatformDatabase;

    private Merchant $merchant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatformDatabase();
        $this->merchant = Merchant::create(['name' => 'Shop', 'slug' => 'shop', 'db_database' => 'shop_testing']);
        $this->dhaka('2026-12-27 10:00');
    }

    protected function tearDown(): void
    {
        $this->emptyPlatformTables();
        parent::tearDown();
    }

    public function test_a_plan_is_made_and_changed(): void
    {
        $this->artisan('platform:plan', ['name' => 'Basic', '--price' => '5000', '--length' => '6 months', '--max-staff' => '3', '--max-products' => '200', '--allow' => ['orders.*', 'products.view']])->assertSuccessful();

        $plan = Plan::sole();
        $this->assertSame(['5000.00', '6 months', 3, 200], [$plan->price, (string) $plan->length(), $plan->max_staff, $plan->max_products]);
        $this->assertTrue($plan->includes('orders.view') && $plan->includes('products.view'));
        $this->assertFalse($plan->includes('products.create'));

        $this->artisan('platform:plan', ['name' => 'Basic', '--max-staff' => 'none', '--remove' => ['orders.delete']])->assertSuccessful();
        $plan = Plan::sole();
        $this->assertSame([null, 200, '5000.00', false], [$plan->max_staff, $plan->max_products, $plan->price, $plan->includes('orders.delete')]);

        $this->artisan('platform:plan')->expectsOutputToContain('Basic')->assertSuccessful();

        $this->artisan('platform:plan', ['name' => 'Full', '--price' => '9000'])->assertSuccessful();
        $this->assertCount(count(PermissionCatalog::storeNames()), Plan::firstWhere('name', 'Full')->permissions);
    }

    public function test_a_plan_refuses_wrong_input_and_server_tools(): void
    {
        foreach ([['--price' => '-1'], ['--length' => 'soon'], ['--max-staff' => 'x'], ['--allow' => ['system.*']], ['--allow' => ['nothing.*']]] as $bad) {
            $this->artisan('platform:plan', ['name' => 'Bad'] + $bad)->assertFailed();
        }
        $this->assertSame(0, Plan::count());
    }

    public function test_the_launch_date_is_set_and_moved(): void
    {
        $this->period($this->merchant, '2026-12-20', null, ['kind' => 'manual', 'reason' => 'Store from before subscriptions']);

        $this->artisan('merchant:subscription', ['slug' => 'shop', '--start' => '2026-12-27', '--length' => '1 year', '--reason' => 'Launch date', '--expired-access' => 'view_only'])->assertSuccessful();

        $status = StoreStatus::of($this->merchant->fresh());
        $this->assertSame(['2026-12-27', '2027-12-27', 'view_only'], [$status->period->starts_on, $status->period->ends_on, $this->merchant->fresh()->expired_access]);
        $this->assertSame(2, Subscription::count(), 'the old row stays as history');

        $this->artisan('merchant:subscription', ['slug' => 'shop', '--end' => '2028-01-15', '--grace' => '5', '--reason' => 'Agreed by phone'])->assertSuccessful();
        $period = StoreStatus::of($this->merchant->fresh())->period;
        $this->assertSame(['2026-12-27', '2028-01-15', 5], [$period->starts_on, $period->ends_on, $period->grace_days]);
    }

    public function test_a_change_that_closes_the_store_now_asks_first(): void
    {
        $this->period($this->merchant, '2026-01-01', null);

        $this->artisan('merchant:subscription', ['slug' => 'shop', '--start' => '2027-02-01', '--length' => '1 year', '--reason' => 'Later launch'])
            ->expectsConfirmation('This closes the store now. Go on?', 'no')->assertFailed();
        $this->assertSame(StoreState::Active, StoreStatus::of($this->merchant->fresh())->state);
        $this->assertSame(1, Subscription::count());

        $this->artisan('merchant:subscription', ['slug' => 'shop', '--start' => '2027-02-01', '--length' => '1 year', '--reason' => 'Later launch'])
            ->expectsConfirmation('This closes the store now. Go on?', 'yes')->assertSuccessful();
        $this->assertSame(StoreState::Scheduled, StoreStatus::of($this->merchant->fresh())->state);
    }

    public function test_changes_need_a_reason_and_valid_dates(): void
    {
        $this->period($this->merchant, '2026-01-01', null);

        $this->artisan('merchant:subscription', ['slug' => 'shop', '--end' => '2027-01-01'])->expectsOutputToContain('reason')->assertFailed();
        $this->artisan('merchant:subscription', ['slug' => 'shop', '--end' => '2027-13-01', '--reason' => 'x'])->assertFailed();
        $this->artisan('merchant:subscription', ['slug' => 'shop', '--plan' => 'Nope', '--reason' => 'x'])->assertFailed();
        $this->artisan('merchant:subscription', ['slug' => 'nobody'])->assertFailed();
        $this->assertSame(1, Subscription::count());
    }

    public function test_a_free_trial_and_no_end_date(): void
    {
        $this->artisan('merchant:subscription', ['slug' => 'shop', '--trial' => '14 days', '--reason' => 'Try it'])->assertSuccessful();
        $period = StoreStatus::of($this->merchant)->period;
        $this->assertSame(['trial', '0.00', '2026-12-27', '2027-01-10'], [$period->kind, $period->price, $period->starts_on, $period->ends_on]);

        $this->artisan('merchant:subscription', ['slug' => 'shop', '--no-end' => true, '--reason' => 'Partner'])->assertSuccessful();
        $this->assertNull(StoreStatus::of($this->merchant)->period->ends_on);
    }

    public function test_a_free_renewal_is_not_called_paid(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-12-31');
        $this->artisan('merchant:subscription', ['slug' => 'shop', '--renew' => true, '--reason' => 'Free year'])->assertSuccessful();

        $new = Subscription::latest('id')->first();
        $this->assertSame(['manual', '0.00', '2027-01-01', '2027-12-31'], [$new->kind, $new->price, $new->starts_on, $new->ends_on]);
    }

    public function test_the_status_and_history_are_shown(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-12-31', ['reason' => 'First year']);

        $this->artisan('merchant:subscription', ['slug' => 'shop'])
            ->expectsOutputToContain('Active')->expectsOutputToContain('2026-12-31')->assertSuccessful();
        $this->assertSame(1, Subscription::count());
    }

    public function test_suspend_and_lift(): void
    {
        $this->period($this->merchant, '2026-01-01', null);
        $this->artisan('merchant:suspend', ['slug' => 'shop'])->assertFailed();
        $this->artisan('merchant:suspend', ['slug' => 'shop', '--reason' => 'Fake products'])->assertSuccessful();
        $this->assertSame(StoreState::Suspended, StoreStatus::of($this->merchant->fresh())->state);

        $this->artisan('merchant:suspend', ['slug' => 'shop', '--lift' => true])->assertSuccessful();
        $this->assertSame(StoreState::Active, StoreStatus::of($this->merchant->fresh())->state);
    }

    public function test_payments_are_listed_approved_rejected_and_recorded(): void
    {
        $this->period($this->merchant, '2026-01-01', '2026-12-31');
        $pay = fn (string $id) => SubscriptionPayment::create(['merchant_id' => $this->merchant->id, 'method' => 'bkash', 'amount' => 5000, 'transaction_id' => $id]);
        [$good, $bad] = [$pay('T1'), $pay('T2')];

        $this->artisan('merchant:payments')->expectsOutputToContain('T1')->assertSuccessful();
        $this->artisan('merchant:payments', ['--approve' => $good->id])->expectsOutputToContain('2027-12-31')->assertSuccessful();
        $this->artisan('merchant:payments', ['--approve' => $good->id])->assertSuccessful();
        $this->assertSame(2, Subscription::count());

        $this->artisan('merchant:payments', ['--reject' => $bad->id])->assertFailed();
        $this->artisan('merchant:payments', ['--reject' => $bad->id, '--note' => 'Not received'])->assertSuccessful();
        $this->assertSame('rejected', $bad->fresh()->status);

        $this->artisan('merchant:payments', ['--record' => 'shop', '--method' => 'cash', '--amount' => '6000'])->expectsOutputToContain('2028-12-31')->assertSuccessful();
        $this->artisan('merchant:payments', ['--record' => 'shop', '--method' => 'bkash', '--amount' => '6000', '--transaction' => 't1'])->expectsOutputToContain('already been used')->assertFailed();
        $this->artisan('merchant:payments', ['--approve' => 999999])->assertFailed();
        $this->assertSame(3, Subscription::count());
    }
}
