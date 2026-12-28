@extends('platform.layouts.app')
@php
    use App\Access\PermissionCatalog;
    $store = $status->merchant;
    $labels = fn (array $names) => implode(', ', array_map(fn ($name) => PermissionCatalog::modules()[explode('.', $name)[0]]['label'].': '.PermissionCatalog::label($name), $names));
@endphp

@section('content')
@include('platform.stores.tabs')

@if($status->period)
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Plan</h2>
        <form method="POST" action="{{ route('platform.stores.plan', $store) }}" class="row g-2 align-items-start">
            @csrf @method('PUT')
            <x-panel.field group="col-md-4" name="plan_id" label="Plan" :value="$plan?->id" :options="['' => 'Full access, no limits'] + $plans->pluck('name', 'id')->all()" />
            <x-panel.field group="col-md-5" name="reason" label="Reason" required maxlength="500" />
            <div class="col-md-3"><label class="form-label d-none d-md-block" aria-hidden="true">&nbsp;</label><button type="submit" class="btn btn-light w-100">Change plan</button></div>
        </form>
    </div>
</div>
@endif

<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">What {{ $store->name }} can use</h2>
        <p>The owner can give staff only what is ticked here. Taking an item away works from the next click; staff settings come back when you give it back.</p>
        @if($added || $removed)
        <div class="alert alert-info">
            @if($removed)<div><strong>Less than the plan:</strong> {{ $labels($removed) }}</div>@endif
            @if($added)<div><strong>More than the plan:</strong> {{ $labels($added) }}</div>@endif
        </div>
        <form method="POST" action="{{ route('platform.stores.access.reset', $store) }}" class="mb-3" data-confirm="Give the store exactly what its plan includes?">@csrf<button type="submit" class="btn btn-light">Follow the plan again</button></form>
        @endif
        <form method="POST" action="{{ route('platform.stores.access.update', $store) }}">
            @csrf @method('PUT')
            <x-admin.permission-checklist :offered="PermissionCatalog::storeNames()" :checked="$current" />
            <button type="submit" class="btn btn-primary mt-3">Save menu access</button>
        </form>
    </div>
</div>
@endsection
