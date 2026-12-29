<?php

namespace App\Platform;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The search fields of a log page. A filter that makes no sense is left out. */
class ActivityFilters
{
    /**
     * @param  list<string>  $actions  what can be chosen
     * @param  array<string, string>  $more  other fields and their rule
     */
    public static function read(Request $request, array $actions, array $more = []): array
    {
        $rules = $more + ['action' => 'string|in:'.implode(',', $actions), 'who' => 'string|max:100', 'from' => 'date_format:Y-m-d', 'to' => 'date_format:Y-m-d'];

        return array_filter(array_intersect_key(Validator::make($request->query(), $rules)->valid(), $rules));
    }

    /** What and when; each page looks for a person in its own way. */
    public static function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['from'] ?? null, fn ($query, $day) => $query->where('created_at', '>=', "{$day} 00:00:00"))
            ->when($filters['to'] ?? null, fn ($query, $day) => $query->where('created_at', '<=', "{$day} 23:59:59"))
            ->orderByDesc('id');
    }

    public static function like(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }
}
