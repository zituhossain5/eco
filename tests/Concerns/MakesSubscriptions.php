<?php

namespace Tests\Concerns;

use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Models\Platform\Subscription;
use Illuminate\Support\Carbon;

/** Subscription rows for tests that use UsesPlatformDatabase or UsesTwoStores. */
trait MakesSubscriptions
{
    /** Replaces every period of the store with one from $start to $end. */
    protected function period(Merchant $merchant, string $start, ?string $end, array $attributes = []): Subscription
    {
        Subscription::where('merchant_id', $merchant->id)->delete();

        return $this->addPeriod($merchant, $start, $end, $attributes);
    }

    protected function addPeriod(Merchant $merchant, string $start, ?string $end, array $attributes = []): Subscription
    {
        return Subscription::create($attributes + [
            'merchant_id' => $merchant->id, 'starts_on' => $start, 'ends_on' => $end, 'price' => 12000, 'kind' => 'paid',
        ]);
    }

    /** @param list<string> $permissions */
    protected function plan(array $permissions = [], array $attributes = []): Plan
    {
        $plan = Plan::create($attributes + ['name' => 'Plan '.uniqid(), 'price' => 12000]);
        foreach ($permissions as $permission) {
            $plan->permissions()->create(['permission' => $permission]);
        }

        return $plan;
    }

    /** Moves the clock to a time in Asia/Dhaka. */
    protected function dhaka(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'Asia/Dhaka'));
    }
}
