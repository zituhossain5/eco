<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\ActivityLog;
use App\Models\Platform\Merchant;
use App\Platform\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The activity log. There is nothing to change or delete here. */
class ActivityController extends PanelController
{
    public function __invoke(Request $request)
    {
        // A filter that makes no sense is left out.
        $filters = Validator::make($request->query(), [
            'store' => 'integer', 'action' => 'string|in:'.implode(',', array_keys(Activity::LABELS)),
            'who' => 'string|max:100', 'from' => 'date_format:Y-m-d', 'to' => 'date_format:Y-m-d',
        ])->valid();
        $filters = array_filter(array_intersect_key($filters, array_flip(['store', 'action', 'who', 'from', 'to'])));

        return view('platform.log', [
            'lines' => ActivityLog::with('merchant')
                ->when($filters['store'] ?? null, fn ($query, $id) => $query->where('merchant_id', $id))
                ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
                ->when($filters['who'] ?? null, fn ($query, $who) => $query->where('actor_name', 'like', '%'.addcslashes($who, '%_\\').'%'))
                ->when($filters['from'] ?? null, fn ($query, $day) => $query->where('created_at', '>=', "{$day} 00:00:00"))
                ->when($filters['to'] ?? null, fn ($query, $day) => $query->where('created_at', '<=', "{$day} 23:59:59"))
                ->orderByDesc('id')->paginate(50)->appends($filters),
            'filters' => $filters, 'stores' => Merchant::orderBy('name')->pluck('name', 'id'), 'actions' => Activity::LABELS,
        ]);
    }
}
