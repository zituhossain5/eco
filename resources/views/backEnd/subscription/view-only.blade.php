@extends('backEnd.layouts.master')
@section('title', 'View only')

@section('content')
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="card mt-5">
                <div class="card-body text-center p-5">
                    <i class="fe-eye h1 text-muted" aria-hidden="true"></i>
                    <h1 class="h3 mt-3">Your store is in view only mode</h1>
                    <p class="text-muted mb-4">The subscription has ended. You can look at your orders, products and reports, but nothing can be added, changed or exported until it is renewed.</p>
                    <a href="{{ route('admin.subscription.show') }}" class="btn btn-primary">Renew</a>
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-light">Dashboard</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
