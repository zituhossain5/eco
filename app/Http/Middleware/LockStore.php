<?php

namespace App\Http\Middleware;

use App\Subscriptions\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Closes the shop of a store that is not started, expired or suspended: every address answers
 * 503 with a neutral page. Runs right after IdentifyMerchant, before sessions and controllers,
 * so a new shop page is closed too without anybody thinking of it.
 *
 * What stays open is listed here: the dashboard (AdminMiddleware locks it, with its own pages),
 * the staff login, and what couriers and payment companies send for orders that already exist.
 */
class LockStore
{
    private const OPEN_NAMES = [
        'admin', 'login', 'logout',
        'admin.password.request', 'admin.password.email', 'admin.password.reset', 'admin.password.update',
        'admin.invitation.show', 'admin.invitation.store', 'admin.support.enter', 'admin.support.leave',
        'pathao.webhook', 'redx.webhook', 'steadfast.webhook',
        'aamarpay.success', 'aamarpay.fail', 'aamarpay.cancel',
        'uddoktapay.verify', 'uddoktapay.ipn', 'uddoktapay.cancel',
        'url-callback', // bKash
        'settings.media',
    ];

    /** Routes without a name: sending the login form, and the logo and staff photos. */
    private const OPEN_URIS = [
        'login',
        'public/uploads/settings/{filename}', 'uploads/settings/{filename}',
        'public/uploads/users/{filename}', 'uploads/users/{filename}',
    ];

    public function __construct(private readonly CurrentStore $store, private readonly Router $router)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $locked = $this->store->isLocked();
        } catch (Throwable $e) {
            // The platform database failed: never guess that a store is open.
            report($e);
            $locked = true;
        }
        if (config('platform.enabled')) {
            // Shop pages need nothing more from the platform, and the database server limits open
            // connections. A page that does need it, such as the dashboard, opens it again by itself.
            DB::disconnect('platform');
        }
        if (! $locked) {
            return $next($request);
        }

        try {
            $route = $this->router->getRoutes()->match($request);
        } catch (HttpExceptionInterface) {
            $route = null;
        }

        return $route && $this->staysOpen($route) ? $next($request) : $this->closed($request);
    }

    public function staysOpen(Route $route): bool
    {
        return in_array($route->getName(), self::OPEN_NAMES, true)
            || in_array($route->uri(), self::OPEN_URIS, true)
            || in_array(AdminMiddleware::class, $this->router->gatherRouteMiddleware($route), true);
    }

    private function closed(Request $request): Response
    {
        $headers = ['Cache-Control' => 'no-store', 'Retry-After' => '3600'];
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => 'This store is temporarily unavailable.'], 503, $headers);
        }

        return response(file_get_contents(resource_path('views/store/unavailable.html')), 503, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
