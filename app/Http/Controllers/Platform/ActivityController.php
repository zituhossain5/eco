<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\ActivityLog;
use App\Models\Platform\Merchant;
use App\Platform\Activity;
use App\Platform\ActivityFilters;
use Illuminate\Http\Request;

/** The activity log. There is nothing to change or delete here. */
class ActivityController extends PanelController
{
    public function __invoke(Request $request)
    {
        $filters = ActivityFilters::read($request, array_keys(Activity::LABELS), ['store' => 'integer']);

        return view('platform.log', [
            'lines' => ActivityFilters::apply(ActivityLog::with('merchant'), $filters)
                ->when($filters['store'] ?? null, fn ($query, $id) => $query->where('merchant_id', $id))
                ->when($filters['who'] ?? null, fn ($query, $who) => $query->where('actor_name', 'like', ActivityFilters::like($who)))
                ->paginate(50)->appends($filters),
            'filters' => $filters, 'stores' => Merchant::orderBy('name')->pluck('name', 'id'), 'actions' => Activity::LABELS,
        ]);
    }
}
