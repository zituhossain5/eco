<?php

namespace App\Http\Middleware;

use App\Access\SystemPermissions;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate in front of every page of the system admin panel: a system account that finished
 * both login steps, is switched on and has the permission SystemPermissions lists for the
 * route. A route that is not on that list is refused for everyone.
 */
class PanelAccess
{
    public const STAMP = 'panel.stamp';

    public function handle(Request $request, Closure $next): Response
    {
        // @can and $request->user() in the panel are about the system account, not a store's.
        Auth::shouldUse('platform');

        $needs = SystemPermissions::forRoute($request->route()?->getName());
        if ($needs === 'guest') {
            return $next($request);
        }

        $guard = Auth::guard('platform');
        $user = $guard->user();
        if (! $user || ! $user->is_active || ! hash_equals($user->loginStamp(), (string) $request->session()->get(self::STAMP))) {
            if ($user) {
                $guard->logout();
                $request->session()->invalidate();
            }

            return $request->expectsJson() ? response()->json(['message' => 'Please log in.'], 401) : redirect()->route('platform.login');
        }

        abort_unless($needs === 'any' || ($needs !== null && $user->allows($needs)), 403);

        return $next($request);
    }
}
