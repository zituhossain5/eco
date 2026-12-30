<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Platform\SubscriptionPayment;
use App\Models\User;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The store owner's subscription page, open and locked. */
class MySubscriptionTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesTwoStores;

    private const PAGE = 'http://a.saas.test/admin/subscription';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        config([
            'platform.subscription.pay_to' => ['bkash' => '01700-000001 (Merchant)', 'nagad' => null, 'bank' => null],
            'platform.subscription.support' => ['phone' => '01800-000002', 'email' => 'help@platform.test'],
        ]);
        $this->period($this->storeA, '2026-01-01', '2026-06-30', ['plan_id' => $this->plan(\App\Access\PermissionCatalog::storeNames(), ['name' => 'Standard', 'price' => 9500])->id]);
        $this->dhaka('2026-06-20 10:00');
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_the_page_shows_plan_dates_amount_and_how_to_pay(): void
    {
        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()))->get(self::PAGE)->assertOk()
            ->assertSeeInOrder(['Active', 'Standard', '30 Jun 2026', '10 days left'])
            ->assertSee('9,500')->assertSee('01700-000001 (Merchant)')->assertSee('01800-000002')->assertSee('help@platform.test')
            ->assertSee('action="'.self::PAGE.'/payments"', false);

        $this->dhaka('2026-07-01 00:00');
        $this->get(self::PAGE)->assertOk()->assertSee('Expired')->assertSee('9,500')->assertSee('01700-000001 (Merchant)');
    }

    public function test_the_page_shows_how_much_of_the_plan_is_used(): void
    {
        $owner = $this->onStore('a', function () {
            User::query()->update(['status' => 0]); // the shared test database may hold accounts
            $this->staffWith('orders.view');

            return $this->owner();
        });
        $this->actingAsAt('a', $owner)->get(self::PAGE)->assertOk()->assertDontSee('Staff accounts');

        \App\Models\Platform\Plan::query()->update(['max_staff' => 3, 'max_products' => 100]);
        $products = $this->onStore('a', fn () => \App\Models\Product::count());
        $this->get(self::PAGE)->assertSeeInOrder(['Staff accounts', '1 of 3', 'Products', "{$products} of 100"]);
    }

    public function test_an_owner_of_a_locked_store_can_send_a_payment_and_stays_locked(): void
    {
        $this->dhaka('2026-07-05 10:00');
        $owner = $this->onStore('a', fn () => $this->owner());

        $this->actingAsAt('a', $owner)->from(self::PAGE)->post(self::PAGE.'/payments', [
            'method' => 'bkash', 'amount' => '9500', 'transaction_id' => 'tx55', 'merchant_id' => $this->storeB->id, 'status' => 'approved',
        ])->assertRedirect(self::PAGE)->assertSessionHasNoErrors();

        $payment = SubscriptionPayment::sole();
        $this->assertSame([$this->storeA->id, 'pending', 'TX55', $owner->email], [$payment->merchant_id, $payment->status, $payment->transaction_id, $payment->submitted_by]);
        $this->get(self::PAGE)->assertSee('TX55')->assertSee('Waiting for approval')->assertSee('Expired');
        $this->get('http://a.saas.test/admin/orders')->assertRedirect(self::PAGE);
    }

    public function test_wrong_payments_come_back_with_a_message(): void
    {
        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()));
        $send = fn (array $data) => $this->from(self::PAGE)->post(self::PAGE.'/payments', $data)->assertRedirect(self::PAGE);

        $send(['method' => 'paypal', 'amount' => '10', 'transaction_id' => 'X'])->assertSessionHasErrors('method');
        $send(['method' => 'bkash', 'amount' => '-5', 'transaction_id' => 'X'])->assertSessionHasErrors('amount');
        $send(['method' => 'bkash', 'amount' => '10'])->assertSessionHasErrors('transaction_id');
        $this->assertSame(0, SubscriptionPayment::count());

        $send(['method' => 'bkash', 'amount' => '10', 'transaction_id' => 'X1']);
        $this->assertSame('X1', SubscriptionPayment::sole()->transaction_id);
        $send(['method' => 'bkash', 'amount' => '10', 'transaction_id' => 'x1'])->assertSessionHasErrors('transaction_id');
        $this->assertSame(1, SubscriptionPayment::count());
    }

    public function test_a_store_sees_only_its_own_payments_and_why_one_was_rejected(): void
    {
        foreach ([[$this->storeA, 'MINE1'], [$this->storeB, 'OTHER1']] as [$store, $id]) {
            SubscriptionPayment::create(['merchant_id' => $store->id, 'method' => 'bkash', 'amount' => 10, 'transaction_id' => $id, 'status' => 'rejected', 'decision_note' => "Note {$id}"]);
        }

        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()))->get(self::PAGE)
            ->assertSee('MINE1')->assertSee('Note MINE1')->assertDontSee('OTHER1');
    }

    public function test_only_the_store_owner_opens_the_page(): void
    {
        $manager = $this->onStore('a', fn () => $this->staffWith('staff.view', 'settings.site'));

        $this->actingAsAt('a', $manager)->get(self::PAGE)->assertStatus(403);
        $this->post(self::PAGE.'/payments', ['method' => 'cash', 'amount' => 10])->assertStatus(403);
        $this->get('http://a.saas.test/admin/users/manage')->assertOk()->assertDontSee('My Subscription')->assertDontSee('days left');
        $this->assertSame(0, SubscriptionPayment::count());
    }

    public function test_the_banner_shows_from_thirty_days_before_the_end(): void
    {
        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()));
        $page = 'http://a.saas.test/admin/coupon/manage';

        $this->dhaka('2026-05-30 10:00');
        $this->get($page)->assertSee('My Subscription')->assertDontSee('days left');
        $this->dhaka('2026-05-31 10:00');
        $this->get($page)->assertSee('30 days left');
        $this->dhaka('2026-06-30 10:00');
        $this->get($page)->assertSee('ends today');

        // Renewed: no banner any more.
        $this->addPeriod($this->storeA, '2026-07-01', '2027-06-30');
        $this->get($page)->assertDontSee('ends today');
    }

    public function test_extra_days_are_shown_with_the_day_the_store_locks(): void
    {
        $this->period($this->storeA, '2026-01-01', '2026-06-15', ['grace_days' => 7]);
        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()));

        $this->get('http://a.saas.test/admin/coupon/manage')->assertOk()->assertSee('22 Jun 2026');
    }

    public function test_a_store_without_an_end_date_has_nothing_to_pay(): void
    {
        $this->period($this->storeA, '2026-01-01', null);
        $this->actingAsAt('a', $this->onStore('a', fn () => $this->owner()));

        $this->get(self::PAGE)->assertOk()->assertSee('No end date')->assertDontSee(self::PAGE.'/payments');
        $this->post(self::PAGE.'/payments', ['method' => 'cash', 'amount' => 10])->assertSessionHasErrors();
        $this->assertSame(0, SubscriptionPayment::count());
    }
}
