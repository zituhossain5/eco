<?php

namespace Tests\Feature\Panel;

use App\Models\Platform\Merchant;
use App\Models\Platform\SubscriptionPayment;
use App\Platform\Overview;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

class OverviewTest extends TestCase
{
    use MakesSubscriptions, UsesPanel, UsesPlatformDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
        $this->dhaka('2026-06-15 12:00');
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_stores_are_counted_once_by_state(): void
    {
        $this->period($this->store('Open'), '2026-01-01', null);
        $this->period($this->store('Soon'), '2026-01-01', '2026-06-20');
        $this->period($this->store('Late'), '2025-01-01', '2026-06-10', ['grace_days' => 10]);
        $this->period($this->store('Gone'), '2025-01-01', '2025-12-31');
        $this->period($this->store('Next'), '2026-07-01', '2027-07-01');
        $this->period($this->store('Blocked', 'suspended'), '2026-01-01', '2026-12-31');

        $this->assertSame(['active' => 1, 'expiring' => 1, 'grace' => 1, 'expired' => 1, 'suspended' => 1, 'scheduled' => 1], app(Overview::class)->counts());
        $page = $this->onPanel($this->systemUser())->get($this->panel(''))->assertOk()->assertSee('Soon')->assertSee('Late')->getContent();
        $this->assertStringNotContainsString('Blocked', explode('<h2 class="h5 mt-0">Backups</h2>', $page)[0], 'only the list of backups names a suspended store');
    }

    public function test_income_is_approved_money_by_the_day_it_was_approved_in_bangladesh(): void
    {
        $store = $this->store('Tea');
        $pay = fn (int $amount, string $status, ?string $decided) => SubscriptionPayment::create([
            'merchant_id' => $store->id, 'method' => 'cash', 'amount' => $amount, 'status' => $status,
            'decided_at' => $decided ? \Illuminate\Support\Carbon::parse($decided, 'Asia/Dhaka') : null,
        ]);
        $pay(100, 'approved', '2026-06-01 00:10');
        $pay(20, 'approved', '2026-05-31 23:50');
        $pay(3, 'approved', '2025-12-31 12:00');
        $pay(5000, 'pending', null);
        $pay(7000, 'rejected', '2026-06-02 12:00');

        $this->assertEquals(['month' => 100, 'last_month' => 20, 'year' => 120, 'total' => 123], app(Overview::class)->income());
        $this->onPanel($this->systemUser())->get($this->panel(''))->assertSee('৳ 120')->assertSee('1 payment is waiting');
    }

    public function test_staff_see_only_what_they_were_given(): void
    {
        $this->period($this->store('Soon'), '2026-01-01', '2026-06-20');
        $this->onPanel($this->systemUser('staff', ['platform.payments.view']))->get($this->panel(''))->assertOk()->assertSee('Income')->assertDontSee('Soon');
        $this->onPanel($this->systemUser('staff', ['platform.merchants.view']))->get($this->panel(''))->assertOk()->assertDontSee('Income')->assertSee('Soon');
        $this->onPanel($this->systemUser('staff'))->get($this->panel(''))->assertOk()->assertDontSee('Income')->assertDontSee('Expiring soon');
    }

    private function store(string $name, string $status = 'active'): Merchant
    {
        return Merchant::create(['name' => $name, 'slug' => strtolower($name), 'db_database' => strtolower($name).'_testing', 'status' => $status]);
    }
}
