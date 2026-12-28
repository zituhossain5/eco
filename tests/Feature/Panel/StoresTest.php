<?php

namespace Tests\Feature\Panel;

use App\Access\StoreAccess;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Merchant;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Stores in the system admin panel: list, details, domains, dates, lock and menu access. */
class StoresTest extends TestCase
{
    use MakesSubscriptions, UsesPanel, UsesTwoStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->dhaka('2026-06-15 12:00');
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_a_system_admin_sees_every_form_of_a_store(): void
    {
        $this->onPanel($this->systemUser());
        $url = "stores/{$this->storeA->id}";
        $this->get($this->panel($url))->assertOk()->assertSee('Subscription')->assertSee('Menu access')->assertSee('Accounts')
            ->assertSee('After the end date')->assertSee('Add domain')->assertSee('Suspend store')->assertSee('Log in as merchant');
        $this->get($this->panel("{$url}/subscription"))->assertOk()->assertSee('name="ends"', false)->assertSee('name="amount"', false);
        $this->get($this->panel("{$url}/access"))->assertOk()->assertSee('name="permission[]"', false);
        $this->get($this->panel("{$url}/staff"))->assertOk()->assertSee('Add account');
    }

    public function test_the_list_shows_states_and_can_be_searched_and_filtered(): void
    {
        $this->period($this->storeA, '2026-01-01', '2026-06-20');
        $this->period($this->storeB, '2025-01-01', '2025-12-31');
        $this->onPanel($this->systemUser());

        $this->get($this->panel('stores'))->assertOk()->assertSee('Store A')->assertSee('b.saas.test')->assertSee('Expired')->assertSee('20 Jun 2026');
        $this->get($this->panel('stores?q=b.saas'))->assertSee('Store B')->assertDontSee('Store A');
        $this->get($this->panel('stores?q=store-a'))->assertSee('Store A')->assertDontSee('Store B');
        $this->get($this->panel('stores?state=expired'))->assertSee('Store B')->assertDontSee('Store A');
        $this->get($this->panel('stores?state=expiring'))->assertSee('Store A')->assertDontSee('Store B');
        $this->get($this->panel('stores?state=suspended'))->assertDontSee('Store A')->assertDontSee('Store B')->assertSee('No stores');
        $this->get($this->panel('stores?state=nonsense&q[]=x'))->assertOk();
    }

    public function test_many_stores_are_read_in_one_go(): void
    {
        $this->period($this->storeA, '2026-01-01', '2026-12-31');
        $this->addPeriod($this->storeA, '2027-01-01', '2027-12-31');
        $all = StoreStatus::ofAll(Merchant::orderBy('id')->get());

        $this->assertSame([$this->storeA->id, $this->storeB->id], array_keys($all));
        foreach ($all as $status) {
            $this->assertEquals(StoreStatus::of($status->merchant)->coveredUntil, $status->coveredUntil);
            $this->assertSame(StoreState::Active, $status->state);
        }
        DB::connection('platform')->enableQueryLog();
        StoreStatus::ofAll(Merchant::orderBy('id')->get());
        $this->assertLessThanOrEqual(3, count(DB::connection('platform')->getQueryLog()));
    }

    public function test_details_show_usage_and_still_open_when_the_store_database_is_broken(): void
    {
        $this->onPanel($this->systemUser());
        $this->get($this->panel("stores/{$this->storeA->id}"))->assertOk()->assertSee('a.saas.test')->assertSee('Products')->assertSee('Orders');

        $this->storeA->update(['db_database' => 'no_such_database_testing']);
        $this->get($this->panel("stores/{$this->storeA->id}"))->assertOk()->assertSee('cannot be opened');
        $this->get($this->panel("stores/{$this->storeA->id}/staff"))->assertOk()->assertSee('cannot be opened');
        $this->get($this->panel('stores/999999'))->assertNotFound();
    }

    public function test_name_and_what_an_expired_store_may_open_can_be_changed(): void
    {
        $this->onPanel($this->systemUser())->put($this->panel("stores/{$this->storeA->id}"), ['name' => 'New name', 'expired_access' => 'view_only', 'db_database' => 'other', 'status' => 'suspended'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $store = $this->storeA->fresh();
        $this->assertSame(['New name', 'view_only', 'active', $this->storeA->db_database], [$store->name, $store->expired_access, $store->status, $store->db_database]);
        $log = ActivityLog::sole();
        $this->assertSame(['store.updated', $this->storeA->id], [$log->action, $log->merchant_id]);
        $this->assertSame('Store A', $log->old_values['name']);
    }

    public function test_domains_can_be_added_made_main_and_removed_but_never_the_last_one(): void
    {
        $this->onPanel($this->systemUser());
        $url = $this->panel("stores/{$this->storeA->id}/domains");
        foreach (['b.saas.test', 'saas.test', 'admin.saas.test', 'not a domain', 'https://x.test/path', ''] as $bad) {
            $this->post($url, ['host' => $bad])->assertSessionHasErrors('host');
        }
        $this->post($url, ['host' => ' Shop-A.Example.TEST '])->assertSessionHasNoErrors();
        $new = $this->storeA->domains()->where('host', 'shop-a.example.test')->sole();
        $this->assertSame(['custom', false], [$new->type, $new->is_primary]);

        $this->put("{$url}/{$new->id}/main")->assertSessionHasNoErrors();
        $this->assertSame('shop-a.example.test', $this->storeA->primaryHost());
        $this->assertSame(1, $this->storeA->domains()->where('is_primary', true)->count());

        // A domain of another store cannot be reached through this one.
        $other = $this->storeB->domains()->sole();
        $this->delete("{$url}/{$other->id}")->assertNotFound();

        $this->delete("{$url}/{$new->id}")->assertSessionHasNoErrors();
        $last = $this->storeA->domains()->sole();
        $this->assertTrue($last->is_primary, 'the domain that is left is the main one');
        $this->delete("{$url}/{$last->id}")->assertSessionHasErrors();
        $this->assertSame(1, $this->storeA->domains()->count());
    }

    public function test_dates_are_corrected_and_added_with_a_reason(): void
    {
        $period = $this->period($this->storeA, '2026-01-01', '2026-12-31');
        $system = $this->systemUser();
        $this->onPanel($system);
        $base = $this->panel("stores/{$this->storeA->id}/periods");

        $this->put("{$base}/{$period->id}", ['starts_on' => '2026-01-01', 'ends_on' => '2027-03-31', 'grace_days' => 5])->assertSessionHasErrors('reason');
        $this->put("{$base}/{$period->id}", ['starts_on' => '2026-01-01', 'ends_on' => '2027-03-31', 'grace_days' => 5, 'reason' => 'Agreed'])->assertSessionHasNoErrors();
        $status = StoreStatus::of($this->storeA);
        $this->assertSame(['2027-03-31', 5, $system->id], [$status->coveredUntil, $status->period->grace_days, $status->period->created_by]);

        // The replaced one is history, and another store's period is not reachable here.
        $this->put("{$base}/{$period->id}", ['starts_on' => '2026-01-01', 'ends_on' => '2028-01-01', 'grace_days' => 0, 'reason' => 'x'])->assertSessionHasErrors();
        $this->put("{$base}/{$this->storeB->subscriptions()->sole()->id}", ['starts_on' => '2026-01-01', 'grace_days' => 0, 'reason' => 'x'])->assertNotFound();

        $this->post($base, ['starts_on' => '2027-04-01', 'ends' => 'length', 'length_count' => 1, 'length_unit' => 'year', 'kind' => 'manual', 'reason' => 'Next year'])->assertSessionHasNoErrors();
        $this->assertSame('2028-04-01', StoreStatus::of($this->storeA)->coveredUntil);
        $this->post($base, ['starts_on' => '2027-05-01', 'ends' => 'date', 'ends_on' => '2027-06-01', 'kind' => 'manual', 'reason' => 'Overlap'])->assertSessionHasErrors();
        $this->post($base, ['starts_on' => '01/05/2027', 'ends' => 'date', 'ends_on' => 'soon', 'kind' => 'manual', 'reason' => 'x'])->assertSessionHasErrors(['starts_on', 'ends_on']);

        $this->get($this->panel("stores/{$this->storeA->id}/subscription"))->assertOk()->assertSee('Agreed')->assertSee('1 Apr 2028');
    }

    public function test_an_empty_end_date_means_no_end(): void
    {
        $period = $this->period($this->storeA, '2026-01-01', '2026-12-31');
        $this->onPanel($this->systemUser())->put($this->panel("stores/{$this->storeA->id}/periods/{$period->id}"), ['starts_on' => '2026-01-01', 'ends_on' => '', 'grace_days' => 0, 'reason' => 'Free for good'])->assertSessionHasNoErrors();
        $this->assertNull(StoreStatus::of($this->storeA)->coveredUntil);
    }

    public function test_suspend_needs_a_reason_and_closes_the_store_at_once(): void
    {
        $this->onPanel($this->systemUser());
        $this->post($this->panel("stores/{$this->storeA->id}/suspend"), [])->assertSessionHasErrors('reason');
        $this->post($this->panel("stores/{$this->storeA->id}/suspend"), ['reason' => 'Not paid'])->assertSessionHasNoErrors();
        $this->assertSame(StoreState::Suspended, StoreStatus::of($this->storeA->fresh())->state);
        $this->get($this->panel("stores/{$this->storeA->id}"))->assertSee('Not paid');

        $this->post($this->panel("stores/{$this->storeA->id}/reactivate"))->assertSessionHasNoErrors();
        $this->assertSame(StoreState::Active, StoreStatus::of($this->storeA->fresh())->state);
    }

    public function test_menu_access_and_plan(): void
    {
        $plan = $this->plan(['orders.view', 'orders.edit']);
        $this->period($this->storeA, '2026-01-01', '2026-12-31');
        $this->addPeriod($this->storeA, '2027-01-01', '2027-12-31');
        $this->onPanel($this->systemUser());
        $url = $this->panel("stores/{$this->storeA->id}");

        $this->put("{$url}/plan", ['plan_id' => $plan->id, 'reason' => 'Smaller plan'])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.edit'], app(StoreAccess::class)->current($this->storeA));
        $this->assertSame([$plan->id, $plan->id], $this->storeA->subscriptions()->inForce()->orderBy('starts_on')->pluck('plan_id')->all(), 'the next period too');

        $this->get("{$url}/access")->assertOk()->assertSee('Orders');
        $this->put("{$url}/access", ['permission' => ['orders.view', 'products.view', 'system.cron', 'nonsense']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['orders.view', 'products.view'], app(StoreAccess::class)->current($this->storeA));

        $this->post("{$url}/access/reset")->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['orders.view', 'orders.edit'], app(StoreAccess::class)->current($this->storeA));
        $this->put("{$url}/plan", ['plan_id' => '', 'reason' => 'Everything'])->assertSessionHasNoErrors();
        $this->assertCount(count(\App\Access\PermissionCatalog::storeNames()), app(StoreAccess::class)->current($this->storeA));
    }

    public function test_staff_see_only_the_forms_they_may_use(): void
    {
        $this->onPanel($this->systemUser('staff', ['platform.merchants.view']));
        $page = $this->get($this->panel("stores/{$this->storeA->id}"))->assertOk();
        $page->assertDontSee('Add domain')->assertDontSee('Suspend')->assertDontSee('Menu access')->assertDontSee('Log in as merchant');
        $this->get($this->panel("stores/{$this->storeA->id}/subscription"))->assertOk()->assertDontSee('Change dates')->assertDontSee('Record a payment');
        $this->get($this->panel("stores/{$this->storeA->id}/staff"))->assertOk()->assertDontSee('Add account');
        $this->get($this->panel('stores'))->assertOk()->assertDontSee('Create store');
    }

    public function test_only_a_system_admin_changes_domains(): void
    {
        $this->onPanel($this->systemUser('staff', ['platform.merchants.view', 'platform.merchants.manage']));
        $url = $this->panel("stores/{$this->storeA->id}/domains");
        $this->post($url, ['host' => 'mine.example.test'])->assertForbidden();
        $this->put("{$url}/{$this->storeA->domains()->sole()->id}/main")->assertForbidden();
        $this->delete("{$url}/{$this->storeA->domains()->sole()->id}")->assertForbidden();
        $this->get($this->panel("stores/{$this->storeA->id}"))->assertOk()->assertSee('a.saas.test')->assertDontSee('Add domain');
    }

    public function test_the_next_period_can_be_corrected_too(): void
    {
        $running = $this->period($this->storeA, '2026-01-01', '2026-12-31');
        $next = $this->addPeriod($this->storeA, '2027-01-01', '2028-12-31');
        $old = $this->addPeriod($this->storeA, '2025-01-01', '2025-12-31');
        $this->onPanel($this->systemUser());
        $page = $this->panel("stores/{$this->storeA->id}/subscription");
        $url = fn ($period) => $this->panel("stores/{$this->storeA->id}/periods/{$period->id}");
        $this->get($page)->assertOk()->assertSee($url($running))->assertSee($url($next))->assertDontSee($url($old));

        // What was typed comes back in its own form only.
        $this->from($page)->put($url($next), ['period' => $next->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-11-30', 'grace_days' => 0])->assertSessionHasErrors('reason');
        $this->assertSame(1, substr_count($this->get($page)->getContent(), 'value="2027-11-30"'));

        $this->put($url($next), ['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'grace_days' => 0, 'reason' => 'Wrong year'])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-31', StoreStatus::of($this->storeA)->coveredUntil);
    }
}
