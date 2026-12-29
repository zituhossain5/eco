{{-- Lines of the activity log. $lines, $withStore --}}
@php
    use App\Support\PanelFormat as Show;
    $text = function (mixed $value) {
        if (is_array($value)) {
            $value = implode(', ', array_map(fn ($item) => is_scalar($item) ? \App\Access\PermissionCatalog::label((string) $item) : json_encode($item), $value));
        }
        return match ($value) { null, '' => 'empty', true => 'yes', false => 'no', default => \Illuminate\Support\Str::limit((string) $value, 300) };
    };
@endphp
@if($lines->isEmpty())
<p class="text-muted mb-0">Nothing yet.</p>
@else
<div class="table-responsive">
    <table class="table table-sm align-top mb-0">
        <thead><tr><th>When</th><th>Who</th>@if($withStore)<th>Store</th>@endif<th>What</th><th>Details</th></tr></thead>
        <tbody>
            @foreach($lines as $line)
            <tr>
                <td class="text-nowrap">{{ Show::time($line->created_at) }}@if($line->ip)<br><small class="text-muted">{{ $line->ip }}</small>@endif</td>
                <td class="text-break">{{ $line->actor_name }}@if($line->via_support)<br><small class="text-muted">as the store owner</small>@endif</td>
                @if($withStore)<td>@if($line->merchant)<a href="{{ route('platform.stores.show', $line->merchant_id) }}">{{ $line->merchant->name }}</a>@else-@endif</td>@endif
                <td>{{ \App\Platform\Activity::LABELS[$line->action] ?? $line->action }}@if($line->subject)<br><small class="text-muted text-break">{{ $line->subject }}</small>@endif</td>
                <td class="small text-break">
                    @foreach($line->new_values ?? [] as $key => $value)
                    <div>{{ str_replace('_', ' ', $key) }}: @if(array_key_exists($key, $line->old_values ?? []))<span class="text-muted">{{ $text($line->old_values[$key]) }}</span> → @endif{{ $text($value) }}</div>
                    @endforeach
                    @foreach(array_diff_key($line->old_values ?? [], $line->new_values ?? []) as $key => $value)
                    <div>{{ str_replace('_', ' ', $key) }}, before: {{ $text($value) }}</div>
                    @endforeach
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
