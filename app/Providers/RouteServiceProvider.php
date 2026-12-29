<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * Note: In Laravel 12, route registration is handled in bootstrap/app.php.
     * This method now only configures rate limiting.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        // Route registration is now handled in bootstrap/app.php (Laravel 12)
        // No need to register routes here anymore
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Public blog comment form: at most 3 per minute and 10 per hour from one IP.
        RateLimiter::for('blog-comments', function (Request $request) {
            return [
                Limit::perMinute(3)->by('blog-comments:m:' . $request->ip()),
                Limit::perHour(10)->by('blog-comments:h:' . $request->ip()),
            ];
        });

        // Customer auth/OTP forms. Each limiter keeps its own counter (plain "throttle:N,M"
        // shares one per-IP counter across every throttled route).
        RateLimiter::for('customer-signin', function (Request $request) {
            return [
                Limit::perMinute(10)->by('signin:ip:' . $request->ip()),
                Limit::perMinutes(15, 20)->by('signin:login:' . strtolower((string) $request->input('login'))),
            ];
        });
        RateLimiter::for('customer-register', fn (Request $request) => Limit::perMinutes(10, 10)->by('register:' . $request->ip()));
        RateLimiter::for('account-verify', fn (Request $request) => Limit::perMinute(10)->by('verify:' . $request->ip()));
        RateLimiter::for('otp-resend', fn (Request $request) => Limit::perMinutes(10, 3)->by('otp-resend:' . $request->ip()));
        // Rider login: per phone number, and a wider limit per address.
        RateLimiter::for('rider-login', fn (Request $request) => [
            Limit::perMinutes(5, 10)->by('rider:' . preg_replace('/\D+/', '', (string) $request->input('phone'))),
            Limit::perMinute(30)->by('rider:ip:' . $request->ip()),
        ]);
        // Order tracking: invoice numbers are short, so they must not be tried one after another.
        RateLimiter::for('order-track', fn (Request $request) => Limit::perMinute(20)->by('order-track:' . $request->ip()));
        // Admin customer search (typing in the invoice customer picker / mobile field).
        RateLimiter::for('admin-customer-search', fn (Request $request) => Limit::perMinute(120)->by('customer-search:' . ($request->user('admin')?->id ?: $request->ip())));
        RateLimiter::for('checkout-otp-resend', fn (Request $request) => Limit::perMinutes(10, 5)->by('checkout-otp:' . $request->ip()));
    }
}
