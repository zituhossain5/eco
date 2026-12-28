@extends('platform.layouts.guest')
@section('title', 'Enter your code')

@section('content')
<h1 class="h4 mt-0 mb-3">Enter your code</h1>
<form method="POST" action="{{ route('platform.two-factor.store') }}">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="code">Code from your authenticator app</label>
        <input type="text" name="code" id="code" autocomplete="one-time-code" maxlength="20" required autofocus aria-describedby="code-help" @class(['form-control', 'form-control-lg', 'is-invalid' => $errors->has('code')])>
        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text" id="code-help">No phone? Type one of your recovery codes instead. Each works once.</div>
    </div>
    <button type="submit" class="btn btn-primary w-100">Log in</button>
</form>
<p class="small mb-0 mt-3"><a href="{{ route('platform.login') }}">Back</a></p>
@endsection
