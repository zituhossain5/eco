@extends('platform.layouts.guest')
@section('title', 'Log in')

@section('content')
<h1 class="h4 mt-0 mb-3">Log in</h1>
<form method="POST" action="{{ route('platform.login.store') }}">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" value="{{ old('email') }}" autocomplete="username" required autofocus @class(['form-control', 'is-invalid' => $errors->has('email')])>
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <input type="password" name="password" id="password" autocomplete="current-password" required @class(['form-control', 'is-invalid' => $errors->has('password')])>
        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <button type="submit" class="btn btn-primary w-100">Next</button>
</form>
<p class="text-muted small mb-0 mt-3">Forgot your password? Ask a system admin for a new link.</p>
@endsection
