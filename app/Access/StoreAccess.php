<?php

namespace App\Access;

use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantPermissionOverride;
use App\Platform\Activity;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Support\Facades\DB;

/**
 * Adds menu items or actions to one store or takes them away, on top of its plan. Staff roles
 * are never changed: when an item is given back, the earlier staff settings work again.
 */
class StoreAccess
{
    public function __construct(private readonly Activity $activity)
    {
    }

    /** @return list<string> what the store has now: its plan, plus and minus its own changes */
    public function current(Merchant $merchant): array
    {
        $plan = StoreStatus::of($merchant)->period?->plan;
        $overrides = MerchantPermissionOverride::where('merchant_id', $merchant->getKey())->pluck('allowed', 'permission');

        return array_values(array_filter(PermissionCatalog::storeNames(),
            fn (string $name) => $overrides[$name] ?? ($plan === null || $plan->includes($name))));
    }

    /** @param array<string, bool> $changes permission => has it */
    public function change(Merchant $merchant, array $changes): void
    {
        $changes = array_intersect_key($changes, array_flip(PermissionCatalog::storeNames()));

        DB::connection('platform')->transaction(function () use ($merchant, $changes) {
            SubscriptionManager::lock($merchant->getKey());
            $before = $this->current($merchant);
            $plan = StoreStatus::of($merchant)->period?->plan;
            foreach ($changes as $permission => $allowed) {
                // A row is only needed where the store differs from its plan (no plan = everything).
                $row = ['merchant_id' => $merchant->getKey(), 'permission' => $permission];
                ($plan === null || $plan->includes($permission)) === $allowed
                    ? MerchantPermissionOverride::where($row)->delete()
                    : MerchantPermissionOverride::updateOrCreate($row, ['allowed' => $allowed]);
            }

            $after = $this->current($merchant);
            if ($before !== $after) {
                $this->activity->record('store.access_changed', $merchant, new: [
                    'removed' => array_values(array_diff($before, $after)), 'added' => array_values(array_diff($after, $before)),
                ]);
            }
        });
    }

    /** Back to exactly what the plan includes. */
    public function followPlan(Merchant $merchant): void
    {
        $plan = StoreStatus::of($merchant)->period?->plan;
        $names = PermissionCatalog::storeNames();
        $this->change($merchant, array_combine($names, array_map(fn ($name) => $plan === null || $plan->includes($name), $names)));
    }
}
