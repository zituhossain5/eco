@extends('platform.layouts.app')
@section('title', 'Payments')

@section('content')
<div class="card">
    <div class="card-body">
        <form method="GET" class="row g-2 mb-3" role="search">
            <div class="col-sm-6 col-lg-4">
                <label class="visually-hidden" for="q">Search</label>
                <input type="search" name="q" id="q" value="{{ $search }}" class="form-control" placeholder="Store or transaction ID">
            </div>
            <div class="col-8 col-sm-4 col-lg-3">
                <label class="visually-hidden" for="payment-status">Status</label>
                <select name="status" id="payment-status" class="form-select">
                    @foreach($filters as $value => $label)<option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-4 col-sm-2"><button type="submit" class="btn btn-light w-100">Search</button></div>
        </form>
        @include('platform.partials.payments', ['withStore' => true])
        @include('platform.partials.pagination', ['page' => $payments])
    </div>
</div>
@endsection
