<?php

namespace Tests\Feature\Panel;

use App\Access\PlanEditor;
use App\Access\StoreAccess;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantPermissionOverride;
use App\Models\Platform\Plan;
use App\Platform\Activity;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\SubscriptionManager;
use App\Subscriptions\SubscriptionProblem;
use LogicException;
use RuntimeException;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** One line per change: who, which store, before and after (prompt §5). */
class ActivityLogTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesPanel, UsesTwoStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_dates_suspension_and_payments_are_logged_with_old_and_new_values(): void
    {
        $manager = app(SubscriptionManager::class);
        $period = $this->period($this->storeA, '2026-01-01', '2026-12-31');
        $manager->correct($period, ['ends_on' => '2027-06-30'], 'Agreed by phone');
        $log = $this->lastLog();
        $this->assertSame(['subscription.corrected', $this->storeA->id, 'command'], [$log->action, $log->merchant_id, $log->actor_type]);
        $this->assertSame('2026-12-31', $log->old_values['ends_on']);
        $this->assertEquals(['ends_on' => '2027-06-30', 'reason' => 'Agreed by phone'], $log->new_values);

        $manager->suspend($this->storeA, 'Not paid');
        $this->assertSame(['store.suspended', ['reason' => 'Not paid']], [$this->lastLog()->action, $this->lastLog()->new_values]);
        $manager->reactivate($this->storeA);
        $this->assertSame('store.reactivated', $this->lastLog()->action);

        $payment = app(PaymentDesk::class)->submit($this->storeA, 'bkash', 500, 'AB12', 'owner@shop.test');
        $this->assertSame('payment.sent', $this->lastLog()->action);
        app(PaymentDesk::class)->reject($payment, 'Wrong amount');
        $this->assertSame('payment.rejected', $this->lastLog()->action);
        app(PaymentDesk::class)->approve($payment);
        $this->assertSame(['subscription.added', 'payment.approved'], ActivityLog::orderByDesc('id')->limit(2)->pluck('action')->reverse()->values()->all());
        app(PaymentDesk::class)->approve($payment);
        $this->assertSame(1, ActivityLog::where('action', 'payment.approved')->count(), 'a second click changes nothing');
    }

    public function test_a_change_that_fails_leaves_no_line(): void
    {
        $this->period($this->storeA, '2026-01-01', '2026-12-31');
        try {
            app(SubscriptionManager::class)->start($this->storeA, '2026-06-01', '2026-07-01', reason: 'Overlaps');
            $this->fail('should overlap');
        } catch (SubscriptionProblem) {
        }
        Merchant::updated(fn () => throw new RuntimeException('database went away'));
        try {
            app(SubscriptionManager::class)->suspend($this->storeA, 'Not paid');
        } catch (RuntimeException) {
        } finally {
            Merchant::flushEventListeners();
        }

        $this->assertSame(0, ActivityLog::count());
        $this->assertSame('active', $this->storeA->fresh()->status);
    }

    public function test_menu_access_and_plans_are_logged_only_when_something_changed(): void
    {
        $access = app(StoreAccess::class);
        $access->change($this->storeA, ['reports.orders' => false, 'orders.view' => true]);
        $log = $this->lastLog();
        $this->assertSame('store.access_changed', $log->action);
        $this->assertEquals(['removed' => ['reports.orders'], 'added' => []], $log->new_values);
        $this->assertSame(1, MerchantPermissionOverride::count());
        $access->change($this->storeA, ['reports.orders' => false]);
        $this->assertSame(1, ActivityLog::count());

        $plan = app(PlanEditor::class)->save(new Plan, ['name' => 'Basic', 'price' => 5000, 'max_staff' => 3], ['orders.view', 'orders.edit']);
        $this->assertSame('plan.created', $this->lastLog()->action);
        app(PlanEditor::class)->save($plan, ['price' => 6000], ['orders.view', 'products.view']);
        $log = $this->lastLog();
        $this->assertSame('plan.updated', $log->action);
        $this->assertEquals(['price' => 5000], $log->old_values);
        $this->assertEquals(['price' => 6000, 'added' => ['products.view'], 'removed' => ['orders.edit']], $log->new_values);
        app(PlanEditor::class)->save($plan->fresh(), ['price' => 6000], ['orders.view', 'products.view']);
        $this->assertSame(3, ActivityLog::count());
    }

    public function test_the_person_is_known_on_the_panel_and_in_a_store(): void
    {
        $system = $this->systemUser();
        $this->onPanel($system)->put($this->panel('account/password'), ['current_password' => 'system-secret', 'password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])->assertSessionHasNoErrors();
        $log = $this->lastLog();
        $this->assertSame(['system', $system->id, $system->name, '127.0.0.1', null], [$log->actor_type, $log->actor_id, $log->actor_name, $log->ip, $log->merchant_id]);

        $this->period($this->storeA, '2026-01-01', now()->addMonth()->toDateString());
        $owner = $this->onStore('a', fn () => $this->owner());
        $this->actingAsAt('a', $owner)->post('http://a.saas.test'.route('admin.subscription.pay', [], false), ['method' => 'bkash', 'amount' => 100, 'transaction_id' => 'XY99'])->assertSessionHasNoErrors();
        $log = $this->lastLog();
        $this->assertSame(['payment.sent', 'store', $owner->id, $this->storeA->id], [$log->action, $log->actor_type, $log->actor_id, $log->merchant_id]);
        $this->assertStringContainsString($owner->email, $log->actor_name);
    }

    public function test_secrets_never_reach_the_log(): void
    {
        app(Activity::class)->record('settings.updated', null, 'x', ['password' => 'a', 'name' => 'Old'], [
            'db_password' => 'b', 'apiToken' => 'c', 'two_factor_secret' => 'd', 'recovery_codes' => ['e'], 'name' => 'New', 'deep' => ['secret_key' => 'f', 'ok' => 1],
        ]);
        $log = $this->lastLog();
        $this->assertSame(['name' => 'Old'], $log->old_values);
        $this->assertEquals(['name' => 'New', 'deep' => ['ok' => 1]], $log->new_values);
    }

    public function test_lines_cannot_be_changed_or_deleted(): void
    {
        app(Activity::class)->record('store.updated', $this->storeA);
        $log = $this->lastLog();
        foreach ([fn () => $log->update(['action' => 'nothing']), fn () => $log->delete()] as $change) {
            try {
                $change();
                $this->fail('The log must stay as it is.');
            } catch (LogicException) {
            }
        }
        $this->assertSame('store.updated', $this->lastLog()->action);
    }

    public function test_logins_are_logged(): void
    {
        $user = $this->systemUser();
        $this->post($this->panel('login'), ['email' => $user->email, 'password' => 'wrong-one']);
        $log = $this->lastLog();
        $this->assertSame(['system.login_failed', 'guest', $user->email], [$log->action, $log->actor_type, $log->subject]);
        $this->assertStringNotContainsString('wrong-one', $log->toJson());

        $this->post($this->panel('login'), ['email' => $user->email, 'password' => 'system-secret']);
        $this->post($this->panel('two-factor'), ['code' => \App\Support\Totp::code($user->two_factor_secret, intdiv(now()->timestamp, 30))]);
        $this->assertSame(['system.login', $user->id], [$this->lastLog()->action, $this->lastLog()->actor_id]);
    }

    private function lastLog(): ActivityLog
    {
        return ActivityLog::orderByDesc('id')->firstOrFail();
    }
}
