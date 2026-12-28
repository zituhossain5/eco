@extends('platform.layouts.guest')
@section('title', 'Protect your account')

@section('content')
<h1 class="h4 mt-0 mb-3">Protect your account</h1>
<p>From now on you log in with your password and a code from your phone.</p>
<ol class="ps-3">
    <li class="mb-2">Install Google Authenticator or Microsoft Authenticator on your phone.</li>
    <li class="mb-2">Add an account in the app and scan this picture, or type the key.
        <div class="text-center my-3">
            <div id="qr" class="d-inline-block bg-white p-2 rounded" data-uri="{{ $uri }}" role="img" aria-label="QR code for the authenticator app"></div>
            <div><code class="user-select-all">{{ implode(' ', str_split($secret, 4)) }}</code></div>
        </div>
    </li>
    <li>Type the six-digit code that the app shows.</li>
</ol>
<form method="POST" action="{{ route('platform.two-factor.confirm') }}">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="code">Code</label>
        <input type="text" name="code" id="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required @class(['form-control', 'form-control-lg', 'is-invalid' => $errors->has('code')])>
        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <button type="submit" class="btn btn-primary w-100">Finish</button>
</form>
@endsection

@section('script')
{{-- Drawn here in the browser: the key never goes to another website --}}
<script src="{{ asset_v('public/backEnd/assets/libs/qrcode/qrcode.js') }}"></script>
<script>
    (() => {
        const box = document.getElementById('qr');
        const qr = qrcode(0, 'M');
        qr.addData(box.dataset.uri);
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4 });
    })();
</script>
@endsection
