@extends('platform.layouts.app')
@section('title', 'Create store')

@section('content')
<form method="POST" action="{{ route('platform.stores.store') }}" id="create-store">
    @csrf
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Store</h2>
                    <x-panel.field name="name" label="Store name" required maxlength="255" />
                    <x-panel.field name="slug" label="Short name" required maxlength="63" autocomplete="off" :help="'The address becomes short-name.'.$domain.'. Only a-z, 0-9 and dashes.'" />
                    <x-panel.field name="custom_domain" label="Own domain (optional)" maxlength="253" placeholder="shop.example.com" />
                    <x-panel.field name="database" label="Database name" required maxlength="64" autocomplete="off" help="First make an empty database in cPanel (MySQL Databases) and give the site's database user all rights on it." />
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Store owner</h2>
                    <x-panel.field name="owner_name" label="Name" required maxlength="255" />
                    <x-panel.field name="owner_email" label="Email" type="email" required maxlength="191" help="The owner gets a link to choose a password." />
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Subscription</h2>
                    <x-panel.field name="plan_id" label="Plan" :options="['' => 'Full access, no limits'] + $plans->mapWithKeys(fn ($plan) => [$plan->id => $plan->name.' ('.\App\Support\PanelFormat::money($plan->price).' for '.$plan->length().')'])->all()" />
                    @include('platform.partials.period-fields', ['start' => $today, 'planText' => 'As long as the plan (1 year without a plan)'])
                    <x-panel.field name="expired_access" label="After the end date" :options="['closed' => 'The owner only sees My Subscription', 'view_only' => 'The owner can look at everything, but not change it']" />
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Create store</button>
            <p class="text-muted mt-2">This can take a few minutes. Keep the page open.</p>
        </div>
    </div>
</form>
@endsection

@section('script')
<script>
    document.getElementById('create-store').addEventListener('submit', event => {
        const button = event.target.querySelector('[type="submit"]');
        setTimeout(() => { button.disabled = true; button.textContent = 'Creating the store…'; });
    });
</script>
@endsection
