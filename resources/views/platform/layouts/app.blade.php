<!DOCTYPE html>
<html lang="en" class="spice-theme spice-admin">
<head>
    @include('platform.layouts.head')
    <style>
        .panel-nav { display: flex; align-items: center; gap: 1.25rem; height: 70px; }
        .panel-nav .nav-link { display: flex; align-items: center; gap: .5rem; min-width: 24px; padding: 0; border: 0; background: none; line-height: 70px; color: inherit; }
        @media (max-width: 575.98px) {
            .logo-box.admin-brand { width: 130px !important; }
            .logo-box .admin-brand__name { white-space: nowrap; }
        }
        [data-theme="dark"] .btn-light, [data-theme="dark"] .nav-tabs .nav-link.active { background: #2b3a2f !important; border-color: #55685a !important; color: #f1f5ee !important; }
        [data-theme="dark"] .btn-light:hover, [data-theme="dark"] .btn-light:focus { background: #38493c !important; }
        .skip-link { position: absolute; left: -9999px; }
        .skip-link:focus { left: 1rem; top: 1rem; z-index: 2000; background: #fff; color: #000; padding: .5rem 1rem; }
    </style>
</head>
@php
    $me = auth('platform')->user();
    // [route, label, icon, permission or null for everybody, more routes of the same menu item]
    $menu = array_filter([
        ['platform.overview', 'Overview', 'fe-airplay', null, []],
        ['platform.stores.index', 'Stores', 'fe-shopping-bag', 'platform.merchants.view', ['platform.stores.*']],
        ['platform.payments.index', 'Payments', 'fe-credit-card', 'platform.payments.view', ['platform.payments.*']],
        ['platform.plans.index', 'Plans', 'fe-layers', 'platform.settings.manage', ['platform.plans.*']],
        ['platform.staff.index', 'System accounts', 'fe-users', 'platform.staff.manage', ['platform.staff.*']],
        ['platform.log', 'Activity log', 'fe-list', 'platform.logs.view', []],
        ['platform.settings', 'Settings', 'fe-settings', 'platform.settings.manage', []],
    ], fn ($item) => Route::has($item[0]) && ($item[3] === null || $me->allows($item[3])));
@endphp
<body data-layout-mode="default" data-theme="light" data-layout-width="fluid" data-topbar-color="dark" data-menu-position="fixed" data-leftbar-color="light" data-leftbar-size="default" data-sidebar-user="false">
<script>document.body.dataset.theme = document.documentElement.dataset.theme || 'light';</script>
<a class="skip-link" href="#content">Skip to the page</a>
<div id="wrapper">
    <div class="navbar-custom">
        <div class="container-fluid">
            <div class="panel-nav float-end">
                <button type="button" class="nav-link admin-appearance-toggle" id="panel-appearance" title="Switch dark mode" aria-label="Switch dark mode">
                    <i class="fe-moon noti-icon" aria-hidden="true"></i>
                    <i class="fe-sun noti-icon" aria-hidden="true"></i>
                </button>
                <a class="nav-link" href="{{ route('platform.account') }}"><i class="fe-user" aria-hidden="true"></i><span class="d-none d-sm-inline">{{ $me->name }}</span><span class="visually-hidden d-sm-none">My account</span></a>
                <form method="POST" action="{{ route('platform.logout') }}">
                    @csrf
                    <button type="submit" class="nav-link"><i class="fe-log-out" aria-hidden="true"></i><span class="d-none d-sm-inline">Log out</span><span class="visually-hidden d-sm-none">Log out</span></button>
                </form>
            </div>
            <div class="logo-box admin-brand">
                <a href="{{ route('platform.overview') }}" class="admin-brand__link"><span class="admin-brand__name">System admin</span></a>
            </div>
            <ul class="list-unstyled topnav-menu topnav-menu-left m-0">
                <li><button type="button" class="button-menu-mobile" id="panel-menu" aria-label="Menu" aria-controls="sidebar-menu" aria-expanded="false"><i class="fe-menu" aria-hidden="true"></i></button></li>
            </ul>
        </div>
    </div>

    <div class="left-side-menu">
        <div class="h-100 overflow-auto">
            <nav id="sidebar-menu" aria-label="Main menu">
                <ul id="side-menu">
                    @foreach($menu as [$route, $label, $icon, , $more])
                    <li @class(['menuitem-active' => request()->routeIs($route, ...$more)])>
                        <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif><i class="{{ $icon }}" aria-hidden="true"></i><span> {{ $label }} </span></a>
                    </li>
                    @endforeach
                </ul>
            </nav>
        </div>
    </div>

    <div class="content-page">
        <main class="content" id="content">
            <div class="container-fluid">
                <div class="d-flex flex-wrap align-items-center gap-2 py-3">
                    <h1 class="h4 m-0">@yield('title')</h1>
                    @yield('title-extra')
                    <div class="ms-auto d-flex flex-wrap gap-2">@yield('actions')</div>
                </div>
                @if(session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
                @endif
                @if(session('warning'))
                <div class="alert alert-warning" role="status">{{ session('warning') }}</div>
                @endif
                @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    @if(count($errors->all()) === 1)
                    {{ $errors->first() }}
                    @else
                    <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    @endif
                </div>
                @endif
                @if(session('link'))
                <div class="card border-warning">
                    <div class="card-body">
                        <label class="form-label" for="one-time-link">One-time link</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="one-time-link" value="{{ session('link') }}" readonly>
                            <button type="button" class="btn btn-primary" data-copy="one-time-link">Copy</button>
                        </div>
                        <p class="form-text mb-0">Send it only to the person it is for. It works once, for {{ intdiv(\App\Platform\Invitations::HOURS, 24) }} days, and is not shown again.</p>
                    </div>
                </div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>
</div>
<script>
    (() => {
        const small = matchMedia('(max-width: 991.98px)');
        const menu = document.getElementById('panel-menu');
        menu.addEventListener('click', () => {
            if (small.matches) {
                menu.setAttribute('aria-expanded', document.body.classList.toggle('sidebar-enable'));
            } else {
                document.body.dataset.leftbarSize = document.body.dataset.leftbarSize === 'condensed' ? 'default' : 'condensed';
            }
        });
        document.querySelector('.content-page').addEventListener('click', () => {
            document.body.classList.remove('sidebar-enable');
            menu.setAttribute('aria-expanded', 'false');
        });
        document.getElementById('panel-appearance').addEventListener('click', () => {
            const theme = document.body.dataset.theme === 'dark' ? 'light' : 'dark';
            document.body.dataset.theme = document.documentElement.dataset.theme = theme;
            try { localStorage.setItem('platform-appearance', theme); } catch {}
        });
        document.addEventListener('click', event => {
            const button = event.target.closest('[data-copy]');
            if (!button) return;
            const field = document.getElementById(button.dataset.copy);
            field.select();
            // The clipboard needs https; the older way also works on a local copy.
            (navigator.clipboard ? navigator.clipboard.writeText(field.value) : Promise.resolve(document.execCommand('copy'))).then(() => { button.textContent = 'Copied'; });
        });
        // <form data-confirm="Question?"> asks before it is sent; no form is sent twice.
        document.addEventListener('submit', event => {
            const form = event.target;
            if (form.dataset.sent || (form.dataset.confirm && !confirm(form.dataset.confirm))) {
                event.preventDefault();
                return;
            }
            if (form.method === 'post') form.dataset.sent = '1';
        });
        window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach(form => delete form.dataset.sent));
    })();
</script>
@yield('script')
</body>
</html>
