@extends('platform.layouts.app')
@section('title', $plan->exists ? 'Plan '.$plan->name : 'New plan')

@section('content')
@if($stores)
<div class="alert alert-info">{{ $stores }} {{ $stores === 1 ? 'store has' : 'stores have' }} this plan. Menu items and limits change for them at once. The price counts from the next renewal.</div>
@endif
<form method="POST" action="{{ $plan->exists ? route('platform.plans.update', $plan) : route('platform.plans.store') }}">
    @csrf
    @if($plan->exists) @method('PUT') @endif
    <div class="card">
        <div class="card-body">
            <div class="row">
                <x-panel.field group="col-md-6 mb-3" name="name" label="Name" :value="$plan->name" required maxlength="100" />
                <x-panel.field group="col-md-6 mb-3" name="is_active" label="Offered for new stores" :value="(int) $plan->is_active" :options="[1 => 'Yes', 0 => 'No, stores that have it keep it']" />
                <x-panel.field group="col-md-4 mb-3" name="price" label="Price (৳)" type="number" step="0.01" min="0" :value="$plan->exists ? (float) $plan->price : null" required />
                <x-panel.field group="col-6 col-md-4 mb-3" name="length_count" label="For how long" type="number" min="1" max="1000" :value="$plan->length_count" required />
                <x-panel.field group="col-6 col-md-4 mb-3" name="length_unit" label="Unit" :value="$plan->length_unit" :options="['day' => 'days', 'month' => 'months', 'year' => 'years']" />
                <x-panel.field group="col-md-6 mb-3" name="max_staff" label="Most active staff accounts" type="number" min="0" :value="$plan->max_staff" help="Empty means no limit. The owner is not counted." />
                <x-panel.field group="col-md-6 mb-3" name="max_products" label="Most products" type="number" min="0" :value="$plan->max_products" help="Empty means no limit." />
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body">
            <h2 class="h5 mt-0">Menu items</h2>
            <x-admin.permission-checklist :offered="\App\Access\PermissionCatalog::storeNames()" :checked="(array) old('permission', $checked)" />
        </div>
    </div>
    <button type="submit" class="btn btn-primary mb-4">Save plan</button>
</form>
@endsection
