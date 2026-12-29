@extends('backEnd.layouts.master')
@section('title', 'Activity log')

@section('content')
<div class="container-fluid">
    <div class="py-3">
        <h1 class="h4 m-0">Activity log</h1>
        <p class="text-muted mb-0">Logins and changes to staff, roles, menu access, subscription and payments of your store. Nobody can change or delete it.</p>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3 align-items-end" role="search">
                <div class="col-12 col-lg-4">
                    <label class="form-label" for="action">What</label>
                    <select name="action" id="action" class="form-select"><option value="">All</option>@foreach($actions as $action => $label)<option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $label }}</option>@endforeach</select>
                </div>
                <div class="col-12 col-lg-4"><label class="form-label" for="who">Who</label><input type="search" name="who" id="who" class="form-control" maxlength="100" placeholder="Name or email" value="{{ $filters['who'] ?? '' }}"></div>
                <div class="col-6 col-lg-2"><label class="form-label" for="from">From</label><input type="date" name="from" id="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></div>
                <div class="col-6 col-lg-2"><label class="form-label" for="to">To</label><input type="date" name="to" id="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></div>
                <div class="col-12"><button type="submit" class="btn btn-primary">Search</button> @if($filters)<a href="{{ route('admin.activity_log') }}" class="btn btn-link">Show all</a>@endif</div>
            </form>
            @include('platform.partials.activity', ['withStore' => false])
            @include('platform.partials.pagination', ['page' => $lines])
        </div>
    </div>
</div>
@endsection
