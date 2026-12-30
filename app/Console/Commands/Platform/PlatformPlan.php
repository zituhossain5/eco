<?php

namespace App\Console\Commands\Platform;

use App\Access\PermissionCatalog;
use App\Access\PlanEditor;
use App\Models\Platform\Plan;
use App\Subscriptions\SubscriptionProblem;
use Illuminate\Console\Command;

/**
 * Makes or changes a plan (App\Access\PlanEditor), as the system admin panel does.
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

    public function handle(PlanEditor $editor): int
    {
        return $this->guarded(function () use ($editor) {
            if ($this->argument('name') === null) {
                return $this->showAll();
            }

            $plan = Plan::firstOrNew(['name' => trim($this->argument('name'))]);
            $length = $this->lengthOption();
            $attributes = array_filter([
                'price' => $this->number('price', 99999999),
                'length_count' => $length?->count,
                'length_unit' => $length?->unit,
            ], fn ($value) => $value !== null);
            foreach (['max_staff' => 'max-staff', 'max_products' => 'max-products'] as $column => $option) {
                if ($this->option($option) !== null) {
                    $attributes[$column] = $this->option($option) === 'none' ? null : (int) $this->number($option, 1000000, true);
                }
            }

            $allow = $this->permissions('allow') ?: ($plan->exists ? [] : PermissionCatalog::storeNames());
            $has = [...$plan->permissions()->pluck('permission')->all(), ...$allow];
            $editor->save($plan, $attributes, array_diff($has, $this->permissions('remove')));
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
