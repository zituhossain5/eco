<?php

namespace App\Http\Controllers\Platform;

use App\Access\PermissionCatalog;
use App\Access\StoreAccess;
use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Models\Platform\Subscription;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What a store can use: its plan, and single items added or taken away. */
class StoreAccessController extends PanelController
{
    public function __construct(private readonly StoreAccess $access)
    {
    }

    public function show(Merchant $merchant)
    {
        $status = StoreStatus::of($merchant);
        $current = $this->access->current($merchant);
        $plan = $status->period?->plan;
        $fromPlan = array_filter(PermissionCatalog::storeNames(), fn ($name) => $plan === null || $plan->includes($name));

        return view('platform.stores.access', [
            'status' => $status, 'plan' => $plan, 'current' => $current,
            'plans' => Plan::where('is_active', true)->orWhere('id', $plan?->id)->orderBy('price')->get(),
            'added' => array_diff($current, $fromPlan), 'removed' => array_diff($fromPlan, $current),
        ]);
    }

    public function update(Request $request, Merchant $merchant)
    {
        $ticked = $request->validate(['permission' => 'array', 'permission.*' => 'string'])['permission'] ?? [];
        $names = PermissionCatalog::storeNames();
        $this->access->change($merchant, array_combine($names, array_map(fn ($name) => in_array($name, $ticked, true), $names)));

        return $this->back($merchant, 'Saved. It counts from the next click in the store.');
    }

    public function reset(Merchant $merchant)
    {
        $this->access->followPlan($merchant);

        return $this->back($merchant, 'The store has exactly what its plan includes again.');
    }

    /** The running period and the ones after it get the plan; what was is history. */
    public function plan(Request $request, Merchant $merchant, SubscriptionManager $subscriptions)
    {
        $input = $request->validate(['plan_id' => ['nullable', Rule::exists(Plan::class, 'id')], 'reason' => 'required|string|max:500']);
        $planId = isset($input['plan_id']) ? (int) $input['plan_id'] : null;
        $this->guarded(fn () => DB::connection('platform')->transaction(function () use ($merchant, $planId, $input, $subscriptions) {
            SubscriptionManager::lock($merchant->id);
            $status = StoreStatus::of($merchant);
            Subscription::where('merchant_id', $merchant->id)->inForce()->orderBy('starts_on')->get()
                ->filter(fn ($period) => $period->id === $status->period?->id || $period->starts_on > $status->today)
                ->reject(fn ($period) => $period->plan_id === $planId)
                ->each(fn ($period) => $subscriptions->correct($period, ['plan_id' => $planId], $input['reason'], $this->me()));
        }));

        return $this->back($merchant, 'The plan is changed. Prices already agreed stay the same until the next renewal.');
    }

    private function back(Merchant $merchant, string $message)
    {
        return redirect()->route('platform.stores.access', $merchant)->with('success', $message);
    }
}
