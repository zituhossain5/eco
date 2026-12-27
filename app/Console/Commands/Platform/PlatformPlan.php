<?php

namespace App\Console\Commands\Platform;

use App\Access\PermissionCatalog;
use App\Models\Platform\Plan;
use App\Subscriptions\SubscriptionProblem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Makes or changes a plan until the system admin panel has a screen for it (Phase 4).
 * A change counts at once for every store that has the plan.
 *
 *   platform:plan                                        show all plans
 *   platform:plan Basic --price=5000 --length="6 months" --max-staff=3 --allow="orders.*" --allow="products.*"
 *   platform:plan Basic --max-staff=none --remove=orders.delete
 */
class PlatformPlan extends Command
{
    use ReadsSubscriptionOptions;

    protected $signature = 'platform:plan
        {name? : Plan name; without it all plans are shown}
        {--price= : Price in taka}
        {--length= : How long one payment lasts, e.g. "1 year"}
        {--max-staff= : Most active staff accounts, or "none"}
        {--max-products= : Most products, or "none"}
        {--allow=* : Permission the plan has; "module.*" for a whole module. A new plan without it has everything}
        {--remove=* : Permission to take out of the plan}';

    protected $description = 'Show, make or change a subscription plan';

    public function handle(): int
    {
        return $this->guarded(function () {
            if ($this->argument('name') === null) {
                return $this->showAll();
            }

            $plan = Plan::firstOrNew(['name' => trim($this->argument('name'))]);
            $length = $this->lengthOption();
            $plan->fill(array_filter([
                'price' => $this->number('price', 99999999),
                'length_count' => $length?->count,
                'length_unit' => $length?->unit,
            ], fn ($value) => $value !== null));
            foreach (['max_staff' => 'max-staff', 'max_products' => 'max-products'] as $column => $option) {
                if ($this->option($option) !== null) {
                    $plan->{$column} = $this->option($option) === 'none' ? null : (int) $this->number($option, 1000000, true);
                }
            }

            $allow = $this->permissions('allow') ?: ($plan->exists ? [] : PermissionCatalog::storeNames());
            $remove = $this->permissions('remove');
            DB::connection('platform')->transaction(function () use ($plan, $allow, $remove) {
                $plan->save();
                foreach ($allow as $permission) {
                    $plan->permissions()->firstOrCreate(['permission' => $permission]);
                }
                $plan->permissions()->whereIn('permission', $remove)->delete();
            });
            $this->info("Plan {$plan->name} saved.");

            return $this->showAll();
        });
    }

    private function showAll(): int
    {
        $this->table(['Plan', 'Price', 'Length', 'Staff', 'Products', 'Permissions'], Plan::withCount('permissions')->orderBy('id')->get()->map(fn ($plan) => [
            $plan->name, $plan->price, (string) $plan->length(), $plan->max_staff ?? 'no limit', $plan->max_products ?? 'no limit',
            $plan->permissions_count.' of '.count(PermissionCatalog::storeNames()),
        ]));

        return self::SUCCESS;
    }

    private function number(string $option, int $max, bool $whole = false): ?string
    {
        $value = $this->option($option);
        if ($value !== null && (! preg_match($whole ? '/^\d+$/' : '/^\d+(\.\d{1,2})?$/', $value) || $value > $max)) {
            throw new SubscriptionProblem("--{$option} must be a number from 0 to {$max}.");
        }

        return $value;
    }

    /** @return list<string> */
    private function permissions(string $option): array
    {
        $names = [];
        foreach ((array) $this->option($option) as $pattern) {
            $names = [...$names, ...(PermissionCatalog::storeMatching($pattern)
                ?: throw new SubscriptionProblem("No store permission matches \"{$pattern}\". Nothing was changed."))];
        }

        return array_values(array_unique($names));
    }
}
