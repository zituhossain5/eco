{{-- Header of every page about one store. $status --}}
@section('title', $status->merchant->name)
@section('title-extra')<x-panel.state :status="$status" />@endsection
@php $store = $status->merchant; @endphp
<ul class="nav nav-tabs nav-bordered mb-3">
    @foreach([
        ['platform.stores.show', 'Store', 'platform.merchants.view'],
        ['platform.stores.subscription', 'Subscription', 'platform.merchants.view'],
        ['platform.stores.access', 'Menu access', 'platform.access.manage'],
        ['platform.stores.staff', 'Accounts', 'platform.merchants.view'],
    ] as [$route, $label, $permission])
    @can($permission)
    <li class="nav-item"><a href="{{ route($route, $store) }}" @class(['nav-link', 'active' => request()->routeIs($route)]) @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a></li>
    @endcan
    @endforeach
</ul>
