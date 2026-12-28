@extends('platform.layouts.guest')
@section('title', 'Choose your password')

@section('content')
<h1 class="h4 mt-0 mb-3">Choose your password</h1>
<p>For <strong>{{ $invitation->email }}</strong></p>
<form method="POST" action="{{ route('platform.invitation.store', $token) }}">
    @csrf
    <input type="email" value="{{ $invitation->email }}" autocomplete="username" hidden>
    <div class="mb-3">
        <label class="form-label" for="password">New password</label>
        <input type="password" name="password" id="password" autocomplete="new-password" minlength="10" maxlength="72" required autofocus aria-describedby="password-help" @class(['form-control', 'is-invalid' => $errors->has('password')])>
        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text" id="password-help">At least 10 characters.</div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="password_confirmation">Same password again</label>
        <input type="password" name="password_confirmation" id="password_confirmation" autocomplete="new-password" required class="form-control">
    </div>
    <button type="submit" class="btn btn-primary w-100">Save password</button>
</form>
@endsection
