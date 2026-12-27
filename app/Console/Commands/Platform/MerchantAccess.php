<?php

namespace App\Console\Commands\Platform;

use App\Access\PermissionCatalog;
use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantPermissionOverride;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Removes menu items or actions from one store, or gives them back, until the system
 * admin panel has a screen for it (Phase 4). Staff roles are never changed: when an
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
                $matches = array_filter(PermissionCatalog::storeNames(), fn (string $name) => Str::is($pattern, $name));
                if ($matches === []) {
                    $this->error("No store permission matches \"{$pattern}\". Nothing was changed.");

                    return self::FAILURE;
                }
                foreach ($matches as $permission) {
                    $changes[$permission] = $allowed;
                }
            }
        }

        foreach ($changes as $permission => $allowed) {
            // No row means allowed, so giving an item back just removes the row.
            $allowed
                ? MerchantPermissionOverride::where(['merchant_id' => $merchant->id, 'permission' => $permission])->delete()
                : MerchantPermissionOverride::updateOrCreate(['merchant_id' => $merchant->id, 'permission' => $permission], ['allowed' => false]);
        }

        $removed = MerchantPermissionOverride::where('merchant_id', $merchant->id)->where('allowed', false)->orderBy('permission')->pluck('permission');
        $this->info($removed->isEmpty() ? "{$merchant->name} has every store permission." : "Removed from {$merchant->name}: ".$removed->implode(', '));

        return self::SUCCESS;
    }
}
