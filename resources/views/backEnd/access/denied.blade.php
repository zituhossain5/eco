@extends('backEnd.layouts.master')
@section('title', 'No access')

@section('content')
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="card mt-5">
                <div class="card-body text-center p-5">
                    <i class="fe-lock h1 text-muted" aria-hidden="true"></i>
                    <h1 class="h3 mt-3">Access denied</h1>
                    <p class="mb-1">You do not have access to this page.</p>
                    @if($visiting ?? false)
                    <p class="text-muted mb-4">Passwords, keys, staff accounts and payments are closed while you are logged in as merchant. The store owner can do this, or a system admin on the system admin panel.</p>
                    @else
                    <p class="text-muted mb-4">Your account does not include this menu item. Ask your store admin if you need it, or choose a page from the menu.</p>
                    @endif
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/admin') }}" class="btn btn-primary">Go back</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
