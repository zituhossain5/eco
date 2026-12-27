<?php

namespace App\Console\Commands\Platform;

use App\Access\PermissionCatalog;
use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantPermissionOverride;
use App\Subscriptions\StoreStatus;
use Illuminate\Console\Command;

/**
 * Adds menu items or actions to one store or takes them away, on top of its plan, until the
 * system admin panel has a screen for it (Phase 4). Staff roles are never changed: when an
 * item is given back, the earlier staff settings work again.
 *
 *   merchant:access demo --remove="reports.*" --remove=orders.delete
 *   merchant:access demo --allow="reports.*"
 */
class MerchantAccess extends Command
{
    protected $signature = 'merchant:access
        {slug : Store short name}
        {--remove=* : Permission to take away; "module.*" for a whole module}
        {--allow=* : Permission to give back; "module.*" for a whole module}';

    protected $description = "Show or change which dashboard permissions a store has";

    public function handle(): int
    {
        $merchant = Merchant::where('slug', $this->argument('slug'))->first();
        if (! $merchant) {
            $this->error("No store called {$this->argument('slug')}.");

            return self::FAILURE;
        }

        $changes = [];
        foreach (['remove' => false, 'allow' => true] as $option => $allowed) {
            foreach ((array) $this->option($option) as $pattern) {
                $matches = PermissionCatalog::storeMatching($pattern);
                if ($matches === []) {
                    $this->error("No store permission matches \"{$pattern}\". Nothing was changed.");

                    return self::FAILURE;
                }
                foreach ($matches as $permission) {
                    $changes[$permission] = $allowed;
                }
            }
        }

        $plan = StoreStatus::of($merchant)->period?->plan;
        foreach ($changes as $permission => $allowed) {
            // A row is only needed where the store differs from its plan (no plan = everything).
            $row = ['merchant_id' => $merchant->id, 'permission' => $permission];
            ($plan === null || $plan->includes($permission)) === $allowed
                ? MerchantPermissionOverride::where($row)->delete()
                : MerchantPermissionOverride::updateOrCreate($row, ['allowed' => $allowed]);
        }

        $rows = MerchantPermissionOverride::where('merchant_id', $merchant->id)->orderBy('permission')->get()->groupBy(fn ($row) => $row->allowed ? 'added' : 'removed');
        $this->info($plan ? "{$merchant->name} has the plan {$plan->name}." : ($rows->has('removed') ? "{$merchant->name} has no plan (full access)." : "{$merchant->name} has every store permission."));
        foreach (['removed' => 'Removed from', 'added' => 'Added to'] as $kind => $label) {
            if ($rows->has($kind)) {
                $this->info("{$label} {$merchant->name}: ".$rows[$kind]->pluck('permission')->implode(', '));
            }
        }

        return self::SUCCESS;
    }
}
