<?php

namespace App\Http\Middleware;

use App\Access\AccessControl;
use App\Access\AdminLoginStamp;
use App\Models\User;
use App\Platform\SupportSession;
use App\Subscriptions\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The gate in front of every dashboard route: a logged-in, active staff account whose
 * store and role include the permission App\Access\PermissionCatalog lists for the route.
 * A route the catalog does not list is refused. In a locked store the owner gets the
 * subscription page (or, with "view only", pages to look at) and staff a short message.
 * During "Log in as merchant" it also ends the visit in time and logs what is saved.
 */
class AdminMiddleware
{
    public function __construct(private readonly AccessControl $access, private readonly CurrentStore $store, private readonly SupportSession $support)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard('admin')->user();
        if (! $user) {
            return redirect()->route('login')->with('error', 'Please login to access admin panel.');
        }

        if ($this->support->isOver($request)) {
            $this->support->leave($request);

            return redirect()->route('login')->with('error', 'Your visit to this store has ended. Start again from the system admin panel.');
        }

        // Old vendor/reseller accounts (those panels were removed) and deactivated staff.
        if ($this->access->isRemovedAccount($user) || ! $this->access->isActive($user)) {
            Auth::guard('admin')->logout();

            return redirect()->route('login')->with('error', 'You do not have permission to access admin panel.');
        }

        // The password was changed somewhere else since this login.
        if (! AdminLoginStamp::holds($request, $user)) {
            Auth::guard('admin')->logout();
            AdminLoginStamp::forget($request);

            return redirect()->route('login')->with('error', 'The password of this account was changed. Please log in again.');
        }

        $route = $request->route()?->getName();
        // ?export=csv on a report page is a download, not looking at a page.
        $reading = $request->isMethodSafe() && ! $request->has('export');
        if ($this->access->allowsRoute($user, $route, $reading)) {
            return $this->support->current() ? $this->visit($request, $next) : $next($request);
        }
        if ($this->access->isLocked()) {
            return $this->locked($request, $user);
        }

        // After login everyone is sent to the dashboard; staff without it start on their first page.
        if ($route === 'admin.dashboard' && ($home = $this->access->homeRoute($user))) {
            return redirect()->route($home);
        }

        return $this->refuse($request);
    }

    /** "Log in as merchant" */
    private function visit(Request $request, Closure $next)
    {
        if ($this->support->setsSecret($request)) {
            return $this->refuse($request);
        }
        $response = $next($request);
        if ($response->getStatusCode() < 400) {
            $this->support->logSaved($request);
        }

        return $response;
    }

    private function locked(Request $request, User $user)
    {
        $owner = $this->access->isOwner($user);
        $viewOnly = $owner && $this->store->isViewOnly();
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => match (true) {
                $viewOnly => 'Your store is in view only mode, so nothing can be saved.',
                $owner => 'Your store is locked. Open My Subscription.',
                default => 'This store is locked. Please contact your store admin.',
            }], 403);
        }

        return match (true) {
            $viewOnly => response()->view('backEnd.subscription.view-only', [], 403),
            $owner => redirect()->route('admin.subscription.show'),
            default => response()->view('backEnd.subscription.locked-staff', [], 403),
        };
    }

    private function refuse(Request $request)
    {
        $visiting = $this->support->current() !== null;
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $visiting ? 'This is not possible while you are logged in as merchant.' : 'You do not have access to this.'], 403);
        }

        return response()->view('backEnd.access.denied', ['visiting' => $visiting], 403);
    }
}
