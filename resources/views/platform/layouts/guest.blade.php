<!DOCTYPE html>
<html lang="en" class="spice-theme spice-admin">
<head>
    @include('platform.layouts.head')
</head>
<body data-theme="light">
<script>document.body.dataset.theme = document.documentElement.dataset.theme || 'light';</script>
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-sm-10 col-md-8 col-lg-6 col-xl-5">
            <p class="text-center text-muted mb-3 mt-md-4">System admin</p>
            <div class="card">
                <div class="card-body p-4">
                    @if(session('success'))
                    <div class="alert alert-success" role="status">{{ session('success') }}</div>
                    @endif
                    @yield('content')
                </div>
            </div>
        </div>
    </div>
</main>
@yield('script')
</body>
</html>
