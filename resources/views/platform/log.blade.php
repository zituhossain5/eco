@extends('platform.layouts.app')
@section('title', 'Activity log')

@section('content')
<div class="card">
    <div class="card-body">
        <form method="GET" class="row g-2 mb-3 align-items-end" role="search">
            <div class="col-6 col-lg-3">
                <label class="form-label" for="store">Store</label>
                <select name="store" id="store" class="form-select"><option value="">All</option>@foreach($stores as $id => $name)<option value="{{ $id }}" @selected((int) ($filters['store'] ?? 0) === $id)>{{ $name }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-lg-3">
                <label class="form-label" for="action">What</label>
                <select name="action" id="action" class="form-select"><option value="">All</option>@foreach($actions as $action => $label)<option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-lg-2"><label class="form-label" for="who">Who</label><input type="search" name="who" id="who" class="form-control" value="{{ $filters['who'] ?? '' }}"></div>
            <div class="col-6 col-lg-2"><label class="form-label" for="from">From</label><input type="date" name="from" id="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></div>
            <div class="col-6 col-lg-2"><label class="form-label" for="to">To</label><input type="date" name="to" id="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></div>
            <div class="col-12"><button type="submit" class="btn btn-light">Search</button> @if($filters)<a href="{{ route('platform.log') }}" class="btn btn-link">Show all</a>@endif</div>
        </form>
        @include('platform.partials.activity', ['withStore' => true])
        @include('platform.partials.pagination', ['page' => $lines])
    </div>
</div>
@endsection
