<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Platform\ActivityLog;
use App\Platform\Activity;
use App\Platform\ActivityFilters;
use App\Platform\MerchantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * The log of one store, for its owner (PermissionCatalog::OWNER_PAGES). People of the company
 * are "Platform team" here: no names, no IP addresses, and no reasons written for the company.
 */
class ActivityLogController extends Controller
{
    private const TEAM = 'Platform team';

    /** Actions that are never about one store. */
    private const PLATFORM_ONLY = ['system.', 'plan.', 'settings.'];

    public function __invoke(Request $request, MerchantContext $merchants)
    {
        $actions = array_filter(Activity::LABELS, fn (string $action) => ! Str::startsWith($action, self::PLATFORM_ONLY), ARRAY_FILTER_USE_KEY);
        $filters = ActivityFilters::read($request, array_keys($actions));

        $lines = ActivityFilters::apply(ActivityLog::where('merchant_id', $merchants->current()->getKey()), $filters)
            ->when($filters['who'] ?? null, fn ($query, $who) => $query->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereIn('actor_type', ['store', 'guest'])->where('actor_name', 'like', ActivityFilters::like($who)))
                ->when(str_contains(strtolower(self::TEAM), strtolower($who)), fn ($query) => $query->orWhereIn('actor_type', ['system', 'command']))))
            ->paginate(50)->appends($filters);
        $lines->through(fn (ActivityLog $line) => $this->forTheStore($line));

        return view('backEnd.activity_log.index', compact('lines', 'filters', 'actions'));
    }

    /** Changes only what the page shows; a line itself can never be saved again. */
    private function forTheStore(ActivityLog $line): ActivityLog
    {
        if (in_array($line->actor_type, ['system', 'command'], true)) {
            $line->forceFill(['actor_name' => self::TEAM, 'ip' => null]);
        }
        if (Str::startsWith($line->action, ['store.', 'subscription.'])) {
            $line->forceFill(['old_values' => Arr::except($line->old_values ?? [], 'reason'), 'new_values' => Arr::except($line->new_values ?? [], 'reason')]);
        }

        return $line;
    }
}
