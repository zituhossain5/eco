@extends('platform.layouts.app')
@section('title', 'Stores')

@php use App\Support\PanelFormat as Show; @endphp

@section('actions')
@can('platform.merchants.manage')
<a href="{{ route('platform.stores.create') }}" class="btn btn-primary">Create store</a>
@endcan
@endsection

@section('content')
<div class="card">
    <div class="card-body">
        <form method="GET" class="row g-2 mb-3" role="search">
            <div class="col-sm-6 col-lg-4">
                <label class="visually-hidden" for="q">Search</label>
                <input type="search" name="q" id="q" value="{{ $search }}" class="form-control" placeholder="Name or domain">
            </div>
            <div class="col-8 col-sm-4 col-lg-3">
                <label class="visually-hidden" for="state">State</label>
                <select name="state" id="state" class="form-select">
                    <option value="">All states</option>
                    @foreach($filters as $value => $label)
                    <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-4 col-sm-2"><button type="submit" class="btn btn-light w-100">Search</button></div>
        </form>

        @if($statuses->isEmpty())
        <p class="text-muted mb-0">No stores found.</p>
        @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Store</th><th>State</th><th>Plan</th><th>End date</th></tr></thead>
                <tbody>
                    @foreach($statuses as $status)
                    <tr>
                        <td>
                            <a href="{{ route('platform.stores.show', $status->merchant) }}" class="fw-bold">{{ $status->merchant->name }}</a>
                            <br><small class="text-muted text-break">{{ $status->merchant->domains->sortByDesc('is_primary')->first()?->host }}</small>
                        </td>
                        <td><x-panel.state :status="$status" /></td>
                        <td>{{ $status->period?->plan?->name ?? 'Full access' }}</td>
                        <td class="text-nowrap">
                            {{ $status->period ? Show::day($status->coveredUntil) : 'No dates' }}
                            @if($status->daysLeft() !== null && $status->daysLeft() >= 0)<br><small class="text-muted">{{ $status->daysLeft() }} {{ $status->daysLeft() === 1 ? 'day' : 'days' }} left</small>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('platform.partials.pagination', ['page' => $statuses])
        @endif
    </div>
</div>
@endsection
