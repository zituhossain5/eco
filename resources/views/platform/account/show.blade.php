@extends('platform.layouts.app')
@section('title', 'My account')

@section('content')
@if($newCodes)
<div class="card border-warning">
    <div class="card-body">
        <h2 class="h5 mt-0">Your recovery codes</h2>
        <p>Write these down or save them in a safe place now. They are shown only this once. If you lose your phone, each code logs you in one time.</p>
        <ul class="list-unstyled row row-cols-2 row-cols-md-4 g-2 mb-0">
            @foreach($newCodes as $code)
            <li class="col"><code>{{ $code }}</code></li>
            @endforeach
        </ul>
    </div>
</div>
@endif

<div class="card">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3 col-lg-2">Name</dt><dd class="col-sm-9 col-lg-10">{{ $user->name }}</dd>
            <dt class="col-sm-3 col-lg-2">Email</dt><dd class="col-sm-9 col-lg-10 text-break">{{ $user->email }}</dd>
            <dt class="col-sm-3 col-lg-2">Role</dt><dd class="col-sm-9 col-lg-10">{{ $user->isAdmin() ? 'System admin' : 'System staff' }}</dd>
        </dl>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Change password</h2>
                <form method="POST" action="{{ route('platform.account.password') }}">
                    @csrf @method('PUT')
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" name="current_password" id="current_password" autocomplete="current-password" required @class(['form-control', 'is-invalid' => $errors->has('current_password')])>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password">New password</label>
                        <input type="password" name="password" id="password" autocomplete="new-password" minlength="10" maxlength="72" required aria-describedby="password-help" @class(['form-control', 'is-invalid' => $errors->has('password')])>
                        <div class="form-text" id="password-help">At least 10 characters.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password_confirmation">Same password again</label>
                        <input type="password" name="password_confirmation" id="password_confirmation" autocomplete="new-password" required class="form-control">
                    </div>
                    <button type="submit" class="btn btn-primary">Change password</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Recovery codes</h2>
                <p>You have {{ count($user->two_factor_recovery_codes ?? []) }} unused codes. New codes replace the old ones.</p>
                <form method="POST" action="{{ route('platform.account.recovery-codes') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="codes_password">Current password</label>
                        <input type="password" name="current_password" id="codes_password" autocomplete="current-password" required @class(['form-control', 'is-invalid' => $errors->codes->has('current_password')])>
                        @error('current_password', 'codes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn-outline-primary">Make new codes</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
