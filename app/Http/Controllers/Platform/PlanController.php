<?php

namespace App\Http\Controllers\Platform;

use App\Access\PermissionCatalog;
use App\Access\PlanEditor;
use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Subscriptions\StoreStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends PanelController
{
    public function index()
    {
        return view('platform.plans.index', ['plans' => Plan::withCount('permissions')->orderByDesc('is_active')->orderBy('price')->get(), 'stores' => $this->storesPerPlan()]);
    }

    public function create()
    {
        return view('platform.plans.form', ['plan' => new Plan, 'checked' => [], 'stores' => 0]);
    }

    public function store(Request $request, PlanEditor $editor)
    {
        return $this->save($request, new Plan, $editor);
    }

    public function edit(Plan $plan)
    {
        return view('platform.plans.form', ['plan' => $plan, 'checked' => $plan->permissions->pluck('permission')->all(), 'stores' => $this->storesPerPlan()[$plan->id] ?? 0]);
    }

    public function update(Request $request, Plan $plan, PlanEditor $editor)
    {
        return $this->save($request, $plan, $editor);
    }

    private function save(Request $request, Plan $plan, PlanEditor $editor)
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique(Plan::class, 'name')->ignore($plan)],
            'price' => 'required|numeric|min:0|max:99999999',
            'length_count' => 'required|integer|min:1|max:1000', 'length_unit' => 'required|in:day,month,year',
            'max_staff' => 'nullable|integer|min:0|max:1000000', 'max_products' => 'nullable|integer|min:0|max:1000000',
            'is_active' => 'required|boolean',
            'permission' => 'required|array', 'permission.*' => 'string',
        ], ['permission.required' => 'Tick at least one menu item.']);

        $editor->save($plan, [
            'name' => $input['name'], 'price' => $input['price'], 'length_count' => (int) $input['length_count'], 'length_unit' => $input['length_unit'],
            'max_staff' => isset($input['max_staff']) ? (int) $input['max_staff'] : null,
            'max_products' => isset($input['max_products']) ? (int) $input['max_products'] : null,
            'is_active' => (bool) $input['is_active'],
        ], array_intersect(PermissionCatalog::storeNames(), $input['permission']));

        return redirect()->route('platform.plans.index')->with('success', "The plan {$plan->name} is saved.");
    }

    /** @return array<int, int> plan id => stores that have it now */
    private function storesPerPlan(): array
    {
        return collect(StoreStatus::ofAll(Merchant::all()))->countBy(fn ($status) => $status->period?->plan_id ?? 0)->all();
    }
}
