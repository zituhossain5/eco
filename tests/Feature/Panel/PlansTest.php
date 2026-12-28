<?php

namespace Tests\Feature\Panel;

use App\Access\PermissionCatalog;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Plan;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

class PlansTest extends TestCase
{
    use MakesSubscriptions, UsesPanel, UsesPlatformDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_a_plan_is_made_and_changed_with_limits_and_menu_items(): void
    {
        $this->onPanel($this->systemUser());
        $this->get($this->panel('plans/create'))->assertOk()->assertSee('Orders');
        $this->post($this->panel('plans'), $this->form(['permission' => ['orders.view', 'products.view', 'system.cron']]))->assertSessionHasNoErrors()->assertRedirect($this->panel('plans'));
        $plan = Plan::sole();
        $this->assertSame(['Basic', '5000.00', 6, 'month', 3, null, true], [$plan->name, $plan->price, $plan->length_count, $plan->length_unit, $plan->max_staff, $plan->max_products, $plan->is_active]);
        $this->assertEqualsCanonicalizing(['orders.view', 'products.view'], $plan->permissions()->pluck('permission')->all());

        $this->get($this->panel("plans/{$plan->id}/edit"))->assertOk()->assertSee('Basic');
        $this->put($this->panel("plans/{$plan->id}"), $this->form(['price' => 6000, 'is_active' => 0, 'permission' => ['orders.view']]))->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertSame(['6000.00', false], [$plan->price, $plan->is_active]);
        $this->assertSame(['orders.view'], $plan->permissions()->pluck('permission')->all());
        $this->assertSame(['plan.created', 'plan.updated'], ActivityLog::orderBy('id')->pluck('action')->all());

        // Switched off: still listed (this page also shows the "saved" notice), not offered for a new store.
        $this->get($this->panel('plans'))->assertOk()->assertSee('Not offered');
        $this->get($this->panel('stores/create'))->assertOk()->assertDontSee('Basic');
    }

    public function test_wrong_input_is_refused(): void
    {
        $this->plan([], ['name' => 'Taken']);
        $this->onPanel($this->systemUser());
        foreach (['name' => 'Taken', 'price' => -1, 'length_count' => 0, 'length_unit' => 'week', 'max_staff' => -2, 'max_products' => 'many'] as $field => $bad) {
            $this->post($this->panel('plans'), $this->form([$field => $bad]))->assertSessionHasErrors($field);
        }
        $this->post($this->panel('plans'), $this->form(['permission' => []]))->assertSessionHasErrors('permission');
        $this->assertSame(1, Plan::count());
    }

    private function form(array $changes = []): array
    {
        return $changes + [
            'name' => 'Basic', 'price' => 5000, 'length_count' => 6, 'length_unit' => 'month', 'max_staff' => 3, 'max_products' => '',
            'is_active' => 1, 'permission' => array_slice(PermissionCatalog::storeNames(), 0, 5),
        ];
    }
}
