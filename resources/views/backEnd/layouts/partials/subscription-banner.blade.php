{{-- A limit of the store's plan was reached (App\Subscriptions\PlanLimits); any form can cause it. --}}
@if($errors->has('limit'))
<div class="container-fluid pt-3"><div class="alert alert-danger mb-0" role="alert">{{ $errors->first('limit') }}</div></div>
@endif
{{-- Tells the store owner that the subscription ends soon or has ended. Staff do not see it. --}}
@php
    $bannerUser = auth('admin')->user();
    $storeStatus = $bannerUser && app(\App\Access\AccessControl::class)->isOwner($bannerUser) && ! request()->routeIs('admin.subscription.*')
        ? app(\App\Subscriptions\CurrentStore::class)->status() : null;
    $bannerDay = fn (?string $day) => $day ? \Carbon\Carbon::parse($day)->format('j M Y') : '';
@endphp
@if($storeStatus && ($storeStatus->isExpiringSoon() || $storeStatus->isViewOnly() || $storeStatus->state === \App\Subscriptions\StoreState::Grace))
<div class="container-fluid pt-3">
    <div @class(['alert mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2', 'alert-danger' => ! $storeStatus->isExpiringSoon(), 'alert-warning' => $storeStatus->isExpiringSoon()]) role="status">
        <span>
            @if($storeStatus->isViewOnly())
                <strong>Your subscription ended on {{ $bannerDay($storeStatus->coveredUntil) }}.</strong>
                Your store is in view only mode: you can look at everything, but nothing can be saved, and the shop is closed.
            @elseif($storeStatus->isExpiringSoon())
                <strong>
                    @if($storeStatus->daysLeft() === 0)
                        Your subscription ends today.
                    @else
                        Your subscription ends on {{ $bannerDay($storeStatus->coveredUntil) }} ({{ $storeStatus->daysLeft() }} {{ $storeStatus->daysLeft() === 1 ? 'day' : 'days' }} left).
                    @endif
                </strong>
                Renew in time so your shop stays open.
            @else
                <strong>Your subscription ended on {{ $bannerDay($storeStatus->coveredUntil) }}.</strong>
                The store still works until {{ $bannerDay($storeStatus->lastOpenDay()) }} and then closes.
            @endif
        </span>
        <a href="{{ route('admin.subscription.show') }}" class="btn btn-sm btn-primary">Renew</a>
    </div>
</div>
@endif
