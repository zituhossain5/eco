<?php

namespace Tests\Feature\Access;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Every address outside the dashboard check, read one by one in the Phase 6 review. A new one fails
 * here until somebody has looked at what a stranger can do with it and adds it to the right list.
 * (Dashboard addresses: RouteCoverageTest. System admin panel: PanelRoutesTest.)
 */
class PublicRoutesTest extends TestCase
{
    /** Anybody may open these. */
    private const EVERYBODY = [
        // The shop
        'GET /', 'GET all-products', 'GET blog/{slug}', 'GET blogs', 'GET brand/{slug}', 'GET brands', 'GET campaign/{slug}', 'GET category/{category}',
        'GET hot-deals', 'GET kitten-packs', 'GET livesearch', 'GET offer', 'GET page/{slug}', 'GET privacy-policy', 'ANY privay-policy', 'GET product/{id}',
        'GET products/{slug}', 'GET quick-view', 'GET return-policy', 'GET return-refund-policy', 'GET search', 'GET shop', 'GET site/contact-us',
        'GET subcategory/{subcategory}', 'GET terms', 'GET complaint',
        // Files and pages for search engines
        'GET media/banners/{key}', 'GET media/setting-images/{key}', 'GET public/uploads/banner/{filename}', 'GET public/uploads/settings/{filename}',
        'GET public/uploads/users/{filename}', 'GET uploads/banner/{filename}', 'GET uploads/settings/{filename}', 'GET uploads/users/{filename}',
        'GET responsive.css', 'GET style.css', 'GET robots.txt', 'GET sitemap.xml', 'GET up',
        // Lists for forms
        'GET ajax-product-childcategory', 'GET ajax-product-subcategory', 'GET ajax/delivery/districts/{division}', 'GET ajax/delivery/thanas/{district}',
        'GET customer/delivery-thanas', 'GET districts', 'GET shipping-charge',
        // The visitor's own cart and checkout (kept in their session)
        'GET add-to-cart/{id}/{qty}', 'GET cart', 'GET cart/change-product', 'GET cart/count', 'GET cart/decrement', 'GET cart/increment', 'GET cart/remove',
        'GET cart/remove-coupon', 'GET cart/sidebar', 'GET cart/update', 'GET mobilecart/count', 'POST cart/store', 'POST kitten-packs/{id}/cart',
        'GET customer/order-track', 'GET customer/checkout', 'POST customer/order-save', 'POST customer/wishlist/toggle',
        // Login pages
        'GET admin', 'GET login', 'POST logout', 'GET admin/forgot-password', 'GET admin/reset-password/{token}', 'GET customer/login', 'POST customer/logout',
        'GET customer/register', 'GET customer/verify', 'GET customer/forgot-password', 'GET customer/verify-reset-otp', 'GET customer/reset-password/{token?}',
        'GET customer/auth/{provider}/redirect', 'GET customer/auth/{provider}/callback', 'GET delivery/login', 'GET delivery/forgot-password',
        'GET delivery/verify-otp', 'GET delivery/reset-password', 'GET sanctum/csrf-cookie',
    ];

    /** Sent by a stranger, so the number of tries is limited. */
    private const LIMITED = [
        'POST login', 'POST admin/forgot-password', 'POST admin/reset-password', 'GET admin/invitation/{token}', 'POST admin/invitation/{token}',
        'GET admin/support/{token}', 'POST admin/support/leave', 'POST blog/{slug}/comments', 'POST cart/apply-coupon', 'POST complaint-store',
        'POST contact/store', 'POST newsletter/subscribe', 'POST incomplete-order/store', 'POST customer/signin', 'POST customer/store',
        'POST customer/verify-account', 'POST customer/resend-otp', 'POST customer/forgot-password', 'POST customer/verify-reset-otp',
        'POST customer/resend-reset-otp', 'POST customer/reset-password', 'GET customer/order-track/result',
        'POST delivery/login', 'POST delivery/forgot-password', 'POST delivery/verify-otp', 'POST delivery/resend-otp', 'POST delivery/reset-password',
    ];

    /** Opened with a long secret in the link, or by the customer the order belongs to. */
    private const NEEDS_A_SECRET_LINK = ['GET customer/order-success/{id}', 'GET digital-download/{token}', 'GET invoice/verify/{token}'];

    /** Called by a payment company or courier; each one checks a secret or asks that company's own server. */
    private const PAYMENTS_AND_COURIERS = [
        'GET|POST aamarpay/checkout', 'GET|POST aamarpay/fail', 'GET|POST aamarpay/success', 'GET aamarpay/cancel', 'GET bkash/checkout-url/callback',
        'ANY bkash/checkout-url/create', 'GET uddoktapay/cancel', 'GET uddoktapay/checkout', 'GET uddoktapay/verify', 'POST uddoktapay/ipn',
        'POST api/pathao/webhook', 'POST api/redx/webhook', 'POST api/steadfast/webhook',
    ];

    /** Error-page tools of the developer package; they answer only with APP_DEBUG=true (see the go-live guide). */
    private const DEBUG_ONLY = ['GET _ignition/health-check', 'POST _ignition/execute-solution', 'POST _ignition/update-config'];

    public function test_every_public_address_has_been_reviewed(): void
    {
        $listed = [...self::EVERYBODY, ...self::LIMITED, ...self::NEEDS_A_SECRET_LINK, ...self::PAYMENTS_AND_COURIERS, ...self::DEBUG_ONLY];
        $found = $this->publicRoutes()->reject(fn ($route) => $this->needsLogin($route))->map(fn ($route) => $this->describe($route))->all();

        $this->assertSame([], array_values(array_diff($found, $listed)), 'New public address: review it, then list it here.');
        $this->assertSame([], array_values(array_diff($listed, $found)), 'These no longer exist: take them out of the list.');
        $this->assertSame([], array_keys(array_filter(array_count_values($listed), fn ($times) => $times > 1)));
    }

    public function test_addresses_that_can_be_guessed_at_are_limited(): void
    {
        $open = $this->publicRoutes()->filter(fn ($route) => in_array($this->describe($route), self::LIMITED, true))
            ->reject(fn ($route) => collect(Route::gatherRouteMiddleware($route))->contains(fn ($name) => is_string($name) && str_contains($name, 'ThrottleRequests')))
            ->reject(fn ($route) => $route->uri() === 'login') // counted in LoginController, per email and address
            ->map(fn ($route) => $this->describe($route))->values()->all();

        $this->assertSame([], $open);
    }

    public function test_only_payment_and_courier_addresses_work_without_the_form_token(): void
    {
        $check = new ReflectionMethod(VerifyCsrfToken::class, 'inExceptArray');
        $without = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== [])
            ->filter(fn ($route) => $check->invoke(app(VerifyCsrfToken::class), Request::create('/'.preg_replace('~\{[^}]+\}~', '1', $route->uri()), 'POST')))
            ->map(fn ($route) => $this->describe($route))->values()->all();

        $this->assertSame([], array_values(array_diff($without, self::PAYMENTS_AND_COURIERS)));
    }

    private function publicRoutes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())
            ->reject(fn ($route) => in_array(AdminMiddleware::class, Route::gatherRouteMiddleware($route), true))
            ->reject(fn ($route) => str_starts_with((string) $route->getName(), 'platform.'));
    }

    private function needsLogin($route): bool
    {
        return array_intersect(array_filter(Route::gatherRouteMiddleware($route), 'is_string'), [\App\Http\Middleware\Customer::class, \App\Http\Middleware\Authenticate::class.':delivery_boy']) !== [];
    }

    private function describe($route): string
    {
        $methods = array_diff($route->methods(), ['HEAD']);

        return (count($methods) > 3 ? 'ANY' : implode('|', $methods)).' '.$route->uri();
    }
}
