{{-- The dashboard's own theme, without anything that belongs to a store --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title') - System admin</title>
<link rel="shortcut icon" href="{{ asset('public/backEnd/assets/images/favicon.ico') }}">
<link rel="stylesheet" href="{{ asset('public/backEnd/assets/css/bootstrap.min.css') }}">
<link rel="stylesheet" href="{{ asset('public/backEnd/assets/css/app.min.css') }}">
<link rel="stylesheet" href="{{ asset('public/backEnd/assets/css/icons.min.css') }}">
<link rel="stylesheet" href="{{ asset_v('public/backEnd/assets/css/custom.css') }}">
<link rel="stylesheet" href="{{ asset_v('public/backEnd/assets/css/admin-brand.css') }}">
<link rel="stylesheet" href="{{ asset('public/backEnd/assets/css/admin-sidebar.css') }}">
<script>
    try {
        if (localStorage.getItem('platform-appearance') === 'dark') document.documentElement.dataset.theme = 'dark';
    } catch {}
</script>
@include('theme.stylesheet')
