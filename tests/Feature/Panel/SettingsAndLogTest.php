<?php

namespace Tests\Feature\Panel;

use App\Models\Platform\ActivityLog;
use App\Platform\Activity;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

class SettingsAndLogTest extends TestCase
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

    public function test_payment_numbers_and_support_reach_my_subscription(): void
    {
        config(['platform.subscription.pay_to.nagad' => '01700-ENV', 'platform.subscription.support.phone' => '01800-ENV']);
        $this->onPanel($this->systemUser())->get($this->panel('settings'))->assertOk()->assertSee('01700-ENV');
        $this->put($this->panel('settings'), ['pay_to' => ['bkash' => '01711-NEW', 'nagad' => '', 'bank' => "Bank X\n123"], 'support' => ['phone' => '01800-ENV', 'email' => 'not-an-email']])
            ->assertSessionHasErrors('support.email');
        $this->put($this->panel('settings'), ['pay_to' => ['bkash' => '01711-NEW', 'nagad' => '', 'bank' => "Bank X\n123"], 'support' => ['phone' => '01800-ENV', 'email' => 'help@system.test']])
            ->assertSessionHasNoErrors();
        $log = ActivityLog::sole();
        $this->assertSame('settings.updated', $log->action);
        $this->assertArrayNotHasKey('support.phone', $log->new_values);

        $this->period($this->storeA, '2026-01-01', now()->addMonth()->toDateString());
        $owner = $this->onStore('a', fn () => $this->owner());
        $this->actingAsAt('a', $owner)->get('http://a.saas.test'.route('admin.subscription.show', [], false))->assertOk()
            ->assertSee('01711-NEW')->assertSee('Bank X')->assertSee('01800-ENV')->assertSee('help@system.test')->assertDontSee('01700-ENV');
    }

    public function test_the_log_can_be_filtered(): void
    {
        $activity = app(Activity::class);
        $activity->record('store.updated', $this->storeA, 'first-line');
        $activity->record('store.suspended', $this->storeB, 'second-line', new: ['reason' => '<b>late</b>']);
        $this->onPanel($this->systemUser('staff', ['platform.logs.view']));

        $this->get($this->panel('log'))->assertOk()->assertSee('first-line')->assertSee('second-line')->assertDontSee('<b>late</b>', false);
        $this->get($this->panel("log?store={$this->storeA->id}"))->assertSee('first-line')->assertDontSee('second-line');
        $this->get($this->panel('log?action=store.suspended'))->assertSee('second-line')->assertDontSee('first-line');
        $this->get($this->panel('log?from='.now()->addDay()->toDateString()))->assertDontSee('first-line');
        $this->get($this->panel('log?from=nonsense&store[]=1&who=command'))->assertOk();
        $this->get($this->panel('log?who=nobody'))->assertDontSee('first-line');
    }
}
