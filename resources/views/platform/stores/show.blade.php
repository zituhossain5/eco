@extends('platform.layouts.app')
@php
    use App\Support\PanelFormat as Show;
    $store = $status->merchant;
@endphp

@section('content')
@include('platform.stores.tabs')

@if($store->status === 'suspended')
<div class="alert alert-danger">Suspended on {{ Show::time($store->suspended_at) }}. Reason: {{ $store->suspend_reason }}</div>
@endif

<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Details</h2>
                <dl class="row">
                    <dt class="col-5 col-sm-4">Plan</dt><dd class="col-7 col-sm-8">{{ $status->period?->plan?->name ?? 'Full access' }}</dd>
                    <dt class="col-5 col-sm-4">End date</dt><dd class="col-7 col-sm-8">{{ $status->period ? Show::day($status->coveredUntil) : 'No dates' }}</dd>
                    <dt class="col-5 col-sm-4">Short name</dt><dd class="col-7 col-sm-8">{{ $store->slug }}</dd>
                    <dt class="col-5 col-sm-4">Database</dt><dd class="col-7 col-sm-8 text-break">{{ $store->db_database }}</dd>
                    <dt class="col-5 col-sm-4">Added</dt><dd class="col-7 col-sm-8 mb-0">{{ Show::time($store->created_at) }}</dd>
                </dl>
                @can('platform.merchants.manage')
                <form method="POST" action="{{ route('platform.stores.update', $store) }}">
                    @csrf @method('PUT')
                    <x-panel.field name="name" label="Store name" :value="$store->name" required maxlength="255" help="For this panel and for emails. The name in the shop itself is set in the store's settings." />
                    <x-panel.field name="expired_access" label="After the end date" :value="$store->expired_access" :options="['closed' => 'The owner only sees My Subscription', 'view_only' => 'The owner can look at everything, but not change it']" />
                    <button type="submit" class="btn btn-primary">Save</button>
                </form>
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Usage</h2>
                @if($usage)
                <dl class="row mb-0">
                    <dt class="col-7 col-sm-5">Products</dt><dd class="col-5 col-sm-7">{{ number_format($usage['products']) }}{{ $status->period?->plan?->max_products !== null ? ' of '.number_format($status->period->plan->max_products) : '' }}</dd>
                    <dt class="col-7 col-sm-5">Active accounts</dt><dd class="col-5 col-sm-7">{{ $usage['staff'] }}{{ $status->period?->plan?->max_staff !== null ? ' (plan: owners + '.$status->period->plan->max_staff.' staff)' : '' }}</dd>
                    <dt class="col-7 col-sm-5">Orders</dt><dd class="col-5 col-sm-7">{{ number_format($usage['orders']) }}</dd>
                    <dt class="col-7 col-sm-5">Orders, last 30 days</dt><dd class="col-5 col-sm-7">{{ number_format($usage['orders_month']) }}</dd>
                    <dt class="col-7 col-sm-5">Last order</dt><dd class="col-5 col-sm-7">{{ Show::time($usage['last_order']) }}</dd>
                    <dt class="col-7 col-sm-5">Customers</dt><dd class="col-5 col-sm-7">{{ number_format($usage['customers']) }}</dd>
                    <dt class="col-7 col-sm-5">Database size</dt><dd class="col-5 col-sm-7 mb-0">{{ $usage['megabytes'] }} MB</dd>
                </dl>
                @else
                <p class="mb-0 text-danger">The store's database cannot be opened. Check in cPanel that the database {{ $store->db_database }} exists and that the site's database user has rights on it.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Domains</h2>
                <ul class="list-group list-group-flush mb-3">
                    @foreach($domains as $domain)
                    <li class="list-group-item bg-transparent px-0 d-flex flex-wrap align-items-center gap-2">
                        <a href="https://{{ $domain->host }}" target="_blank" rel="noopener" class="text-break">{{ $domain->host }}</a>
                        @if($domain->is_primary)<span class="badge bg-secondary">Main</span>@endif
                        @can('platform.merchants.manage')
                        @if($domains->count() > 1)
                        <span class="ms-auto d-flex gap-1">
                            @unless($domain->is_primary)
                            <form method="POST" action="{{ route('platform.stores.domains.main', [$store, $domain]) }}">@csrf @method('PUT')<button type="submit" class="btn btn-sm btn-light">Make main<span class="visually-hidden"> {{ $domain->host }}</span></button></form>
                            @endunless
                            <form method="POST" action="{{ route('platform.stores.domains.destroy', [$store, $domain]) }}" data-confirm="Remove {{ $domain->host }}? The shop no longer opens on this address.">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger">Remove<span class="visually-hidden"> {{ $domain->host }}</span></button></form>
                        </span>
                        @endif
                        @endcan
                    </li>
                    @endforeach
                </ul>
                @can('platform.merchants.manage')
                <form method="POST" action="{{ route('platform.stores.domains.store', $store) }}">
                    @csrf
                    <x-panel.field name="host" label="New domain" required maxlength="253" placeholder="shop.example.com" help="It must also be added in cPanel, with an SSL certificate." />
                    <button type="submit" class="btn btn-light">Add domain</button>
                </form>
                @endcan
            </div>
        </div>

        @can('platform.support.login')
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Log in as merchant</h2>
                <p>Opens the store's dashboard as its owner, for {{ \App\Platform\SupportSession::MINUTES }} minutes, also when the store is locked. Everything you save is logged with your name. Passwords, keys and staff accounts stay closed.</p>
                <form method="POST" action="{{ route('platform.stores.support', $store) }}">
                    @csrf
                    <x-panel.field id="support_reason" name="reason" label="Why?" required maxlength="500" placeholder="For example: the owner asked for help with couriers" />
                    <button type="submit" class="btn btn-light">Log in as merchant</button>
                </form>
            </div>
        </div>
        @endcan

        @can('platform.subscriptions.manage')
        <div class="card">
            <div class="card-body">
                @if($store->status === 'suspended')
                <h2 class="h5 mt-0">Open again</h2>
                <p>The store works again, if its dates allow it.</p>
                <form method="POST" action="{{ route('platform.stores.reactivate', $store) }}">@csrf<button type="submit" class="btn btn-primary">Open the store again</button></form>
                @else
                <h2 class="h5 mt-0">Suspend</h2>
                <p>Closes the shop and the dashboard now, whatever the dates say. Nothing is deleted.</p>
                <form method="POST" action="{{ route('platform.stores.suspend', $store) }}" data-confirm="Suspend {{ $store->name }}? The shop closes for customers at once.">
                    @csrf
                    <x-panel.field name="reason" label="Reason" required maxlength="500" help="Only seen on this panel." />
                    <button type="submit" class="btn btn-outline-danger">Suspend store</button>
                </form>
                @endif
            </div>
        </div>
        @endcan
    </div>
</div>

@if($activity !== null)
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Latest activity</h2>
        @include('platform.partials.activity', ['lines' => $activity, 'withStore' => false])
    </div>
</div>
@endif
@endsection
