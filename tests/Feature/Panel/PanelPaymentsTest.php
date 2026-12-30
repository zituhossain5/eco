<?php

namespace Tests\Feature\Panel;

use App\Models\Platform\Merchant;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\StoreStatus;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

class PanelPaymentsTest extends TestCase
{
    use MakesSubscriptions, UsesPanel, UsesPlatformDatabase;

    private Merchant $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
        $this->dhaka('2026-06-15 12:00');
        $this->store = Merchant::create(['name' => 'Tea Shop', 'slug' => 'tea', 'db_database' => 'tea_testing']);
        $this->period($this->store, '2026-01-01', '2026-12-31', ['plan_id' => $this->plan(['orders.view'])->id]);
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_the_list_starts_with_what_waits(): void
    {
        $this->sent('AA11');
        app(PaymentDesk::class)->reject($this->sent('BB22'), 'Not received');
        $this->onPanel($this->systemUser('staff', ['platform.payments.view']));

        $this->get($this->panel('payments'))->assertOk()->assertSee('AA11')->assertDontSee('BB22');
        $this->get($this->panel('payments?status=rejected'))->assertSee('BB22')->assertDontSee('AA11');
        $this->get($this->panel('payments?status=all&q=bb22'))->assertSee('BB22')->assertDontSee('AA11');
        $this->get($this->panel('payments?status=all&q=tea'))->assertSee('BB22')->assertSee('AA11');
    }

    public function test_approving_extends_the_store_once(): void
    {
        $payment = $this->sent('AA11');
        $system = $this->systemUser();
        $this->onPanel($system)->get($this->panel("payments/{$payment->id}"))->assertOk()->assertSee('Tea Shop')->assertSee('AA11');
        $this->post($this->panel("payments/{$payment->id}/approve"), ['ends' => 'plan'])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-31', StoreStatus::of($this->store)->coveredUntil);
        $this->assertSame([$system->id, 'approved'], [$payment->fresh()->decided_by, $payment->fresh()->status]);

        $this->post($this->panel("payments/{$payment->id}/approve"), ['ends' => 'plan'])->assertSessionHas('warning');
        $this->assertSame('2027-12-31', StoreStatus::of($this->store)->coveredUntil);
        $this->post($this->panel("payments/{$payment->id}/reject"), ['note' => 'Too late'])->assertSessionHasErrors();
    }

    public function test_other_dates_can_be_chosen_when_approving(): void
    {
        $payment = $this->sent('AA11');
        $this->onPanel($this->systemUser());
        $this->post($this->panel("payments/{$payment->id}/approve"), ['ends' => 'date', 'ends_on' => 'x'])->assertSessionHasErrors('ends_on');
        $this->post($this->panel("payments/{$payment->id}/approve"), ['ends' => 'length', 'length_count' => 6, 'length_unit' => 'month', 'note' => 'Half year'])->assertSessionHasNoErrors();
        $this->assertSame('2027-06-30', StoreStatus::of($this->store)->coveredUntil);
    }

    public function test_rejecting_needs_a_note(): void
    {
        $payment = $this->sent('AA11');
        $this->onPanel($this->systemUser());
        $this->post($this->panel("payments/{$payment->id}/reject"), [])->assertSessionHasErrors('note');
        $this->post($this->panel("payments/{$payment->id}/reject"), ['note' => 'Not received'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'Not received'], [$payment->fresh()->status, $payment->fresh()->decision_note]);
        $this->assertSame('2026-12-31', StoreStatus::of($this->store)->coveredUntil);
    }

    public function test_money_received_directly_is_saved_and_extends_at_once(): void
    {
        $this->onPanel($this->systemUser());
        $url = $this->panel("stores/{$this->store->id}/payments");
        $this->post($url, ['method' => 'bkash', 'amount' => 12000])->assertSessionHasErrors('transaction_id');
        $this->post($url, ['method' => 'cash', 'amount' => 12000, 'note' => 'Paid at the office'])->assertSessionHasNoErrors();
        $this->assertSame('approved', SubscriptionPayment::sole()->status);
        $this->assertSame('2027-12-31', StoreStatus::of($this->store)->coveredUntil);
    }

    private function sent(string $id): SubscriptionPayment
    {
        return app(PaymentDesk::class)->submit($this->store, 'bkash', 12000, $id, 'owner@tea.test');
    }
}
