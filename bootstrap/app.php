<?php

require_once __DIR__.'/../app/helpers.php';

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // System admin panel: own address, own middleware group, nothing shared with the stores
            Route::middleware('platform')->prefix('system')->name('platform.')->group(__DIR__.'/../routes/platform.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // =================================================================
        // 🛡️ Global Middleware
        // =================================================================
        $middleware->use([
            \App\Http\Middleware\TrustProxies::class,
            // Multi-store platform: pick the store by domain before anything reads the
            // database, cache or session (no-op while config platform.enabled is false)
            \App\Http\Middleware\IdentifyMerchant::class,
            // Closes the shop of a store whose subscription ended or that is suspended
            \App\Http\Middleware\LockStore::class,
            // 301s for retired URLs (config/seo_redirects.php), before routing
            \App\Http\Middleware\SeoRedirects::class,
            \Illuminate\Http\Middleware\HandleCors::class,
            \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
            \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
            \App\Http\Middleware\TrimStrings::class,
            \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        ]);

        // =================================================================
        // 🌐 Web Middleware Group
        // =================================================================
        // One CSRF check only: App\Http\Middleware\VerifyCsrfToken (appended below) carries the
        // exception list for courier webhooks and payment callbacks. Laravel's default copy knew
        // nothing of that list and answered those requests with 419.
        $middleware->web(remove: [
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            // প্রোডাক্ট লিঙ্ক শেয়ার থেকে ট্রাফিক সোর্স (referrer / fbclid — utm লাগে না)
            \App\Http\Middleware\TrackTrafficSource::class,
            \App\Http\Middleware\NormalizeAdminDateInputs::class,
        ]);

        // =================================================================
        // 🏢 System admin panel (routes/platform.php)
        // =================================================================
        $middleware->group('platform', [
            \App\Http\Middleware\PanelHost::class,
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            // Laravel's own check: the store's copy has a list of exceptions the panel must not have
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \App\Http\Middleware\PanelAccess::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);

        // =================================================================
        // 🔌 API Middleware Group
        // =================================================================
        $middleware->api(prepend: [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);

        // API throttle is handled by default in Laravel 12

        // =================================================================
        // 🏷️ Middleware Aliases
        // =================================================================
        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
            'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
            'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
            'can' => \Illuminate\Auth\Middleware\Authorize::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
            'signed' => \App\Http\Middleware\ValidateSignature::class,
            'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
            'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,

            // Spatie Permission Middleware
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,

            // Custom Middleware
            'lock' => \App\Http\Middleware\LockAccount::class,
            'customer' => \App\Http\Middleware\Customer::class,
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'ipcheck' => \App\Http\Middleware\IpFilter::class,
            'check_refer' => \App\Http\Middleware\CheckReffer::class,
            'demo_mode' => \App\Http\Middleware\DemoModeMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The panel has its own error page: the store ones belong to a shop.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! app(\App\Platform\MerchantContext::class)->isPanel() || $request->expectsJson()) {
                return null;
            }

            return response()->view('platform.error', ['status' => $e->getStatusCode()], $e->getStatusCode(), $e->getHeaders());
        });
    })->create();
