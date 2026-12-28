@extends('platform.layouts.app')
@section('title', 'Plans')

@section('actions')<a href="{{ route('platform.plans.create') }}" class="btn btn-primary">New plan</a>@endsection

@section('content')
<div class="card">
    <div class="card-body">
        @if($plans->isEmpty())
        <p class="text-muted mb-0">No plans yet. A store without a plan has full access and no limits.</p>
        @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Plan</th><th>Price</th><th>Staff</th><th>Products</th><th>Menu items</th><th>Stores</th></tr></thead>
                <tbody>
                    @foreach($plans as $plan)
                    <tr>
                        <td><a href="{{ route('platform.plans.edit', $plan) }}" class="fw-bold">{{ $plan->name }}</a>@unless($plan->is_active)<br><span class="badge bg-secondary">Not offered</span>@endunless</td>
                        <td class="text-nowrap">{{ \App\Support\PanelFormat::money($plan->price) }} for {{ $plan->length() }}</td>
                        <td>{{ $plan->max_staff ?? 'No limit' }}</td>
                        <td>{{ $plan->max_products !== null ? number_format($plan->max_products) : 'No limit' }}</td>
                        <td>{{ $plan->permissions_count }} of {{ count(\App\Access\PermissionCatalog::storeNames()) }}</td>
                        <td>{{ $stores[$plan->id] ?? 0 }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection
