@extends('platform.layouts.app')
@section('title', 'Settings')

@section('content')
@unless($mailReady)
<div class="alert alert-warning">No mail account is set for the platform, so reminders and password links are not emailed. Fill in PLATFORM_MAIL_* in the .env file on the server.</div>
@endunless
<form method="POST" action="{{ route('platform.settings.update') }}">
    @csrf @method('PUT')
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Where stores pay</h2>
                    <p>Store owners see this on My Subscription. An empty one is not shown.</p>
                    @foreach(['pay_to.bkash', 'pay_to.nagad', 'pay_to.bank'] as $key)
                    @include('platform.partials.setting', ['type' => $key === 'pay_to.bank' ? 'textarea' : 'text'])
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Support</h2>
                    <p>How store owners reach you.</p>
                    @foreach(['support.phone', 'support.email'] as $key)
                    @include('platform.partials.setting', ['type' => $key === 'support.email' ? 'email' : 'text'])
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <button type="submit" class="btn btn-primary">Save settings</button>
</form>
@endsection
