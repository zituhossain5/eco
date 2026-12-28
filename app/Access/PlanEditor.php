<?php

namespace App\Access;

use App\Models\Platform\Plan;
use App\Platform\Activity;
use Illuminate\Support\Facades\DB;

/** Saves a plan with its permissions. A change counts at once for every store that has the plan. */
class PlanEditor
{
    public function __construct(private readonly Activity $activity)
    {
    }

    /** @param list<string> $permissions everything the plan includes from now on */
    public function save(Plan $plan, array $attributes, array $permissions): Plan
    {
        $permissions = array_values(array_intersect(PermissionCatalog::storeNames(), $permissions));

        return DB::connection('platform')->transaction(function () use ($plan, $attributes, $permissions) {
            $isNew = ! $plan->exists;
            $before = $isNew ? [] : $plan->permissions()->pluck('permission')->all();
            $plan->fill($attributes);
            $old = $isNew ? [] : array_intersect_key($plan->getOriginal(), $plan->getDirty());
            $new = $plan->getDirty();
            $plan->save();

            $added = array_values(array_diff($permissions, $before));
            $removed = array_values(array_diff($before, $permissions));
            $plan->permissions()->whereIn('permission', $removed)->delete();
            foreach ($added as $permission) {
                $plan->permissions()->create(['permission' => $permission]);
            }
            $plan->unsetRelation('permissions');

            if ($isNew) {
                $this->activity->record('plan.created', null, $plan->name, [], $new + ['permissions' => $permissions]);
            } elseif ($new || $added || $removed) {
                $this->activity->record('plan.updated', null, $plan->name, $old, $new + array_filter(['added' => $added, 'removed' => $removed]));
            }

            return $plan;
        });
    }
}
