<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccessControl;
use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Support\Facades\Auth;
use App\Platform\Activity;
use App\Platform\SupportSession;
use App\Subscriptions\CurrentStore;
use App\Support\AdminOrderNotification;

class LoginController extends Controller
{
    use AuthenticatesUsers {
        logout as private logoutAccount;
    }

    public function logout(\Illuminate\Http\Request $request)
    {
        $support = app(SupportSession::class);

        // "Log in as merchant": the owner stays logged in on their own devices, also when the hour is over.
        return $support->current() || $support->isOver($request)
            ? app(\App\Http\Controllers\Admin\SupportLoginController::class)->leave($request)
            : $this->logoutAccount($request);
    }

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/admin/dashboard';

    /**
     * The user has been authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  mixed  $user
     * @return mixed
     */
    protected function authenticated(\Illuminate\Http\Request $request, $user)
    {
        // Deactivated accounts and the old vendor/reseller accounts stay out.
        if (! $this->mayUseDashboard($user)) {
            Auth::guard('admin')->logout();
            app(Activity::class)->inStore('staff.login_failed', $user->email);
            return redirect()->back()->with('error', 'You do not have permission to access this system.');
        }

        app(Activity::class)->inStore('staff.login', $user->email);
        AdminOrderNotification::flagAfterLogin();
        return redirect()->intended($this->redirectPath());
    }

    /** The home page of a locked store is closed, so logging out goes to the login page. */
    protected function loggedOut(\Illuminate\Http\Request $request)
    {
        return app(CurrentStore::class)->isLocked() ? redirect()->route('login') : null;
    }

    private function mayUseDashboard($user): bool
    {
        $access = app(AccessControl::class);

        return $access->isActive($user) && ! $access->isRemovedAccount($user);
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        // Somebody already logged in goes to the dashboard. An account that may not use it
        // sees the login page, so another person can log in.
        $this->middleware(function ($request, $next) {
            $user = Auth::guard('admin')->user();
            if ($user && $this->mayUseDashboard($user)) {
                return redirect()->route('admin.dashboard');
            }
            return $next($request);
        })->except('logout');
    }

        /**
     * Attempt to log the user into the application.
     */
    protected function attemptLogin(\Illuminate\Http\Request $request)
    {
        // An account that may not use the dashboard is logged out first
        if (Auth::guard('admin')->check()) {
            Auth::guard('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        
        // Call parent attemptLogin method
        $attempt = $this->guard()->attempt(
            $this->credentials($request), 
            $request->filled('remember')
        );
        
        // Log attempt result for debugging
        if (!$attempt) {
            \Log::warning('Login failed', [
                'email' => $request->input('email'),
                'guard' => 'admin'
            ]);
        }
        
        return $attempt;
    }
    
    /**
     * Handle a failed login attempt.
     */
    protected function sendFailedLoginResponse(\Illuminate\Http\Request $request)
    {
        \Log::warning('Login failed - sendFailedLoginResponse', [
            'email' => $request->input('email'),
            'errors' => ['email' => trans('auth.failed')]
        ]);
        
        app(Activity::class)->inStore('staff.login_failed', (string) $request->input('email'));

        return redirect()->back()
            ->withInput($request->only('email', 'remember'))
            ->withErrors(['email' => trans('auth.failed')]);
    }

    /**
     * Get the guard to be used during authentication.
     */
    protected function guard()
    {
        return Auth::guard('admin');
    }

    /**
     * Get the login credentials from the request.
     */
    protected function credentials(\Illuminate\Http\Request $request)
    {
        $login = $request->input('email');
        $password = $request->input('password');

        // Admin login page - only support email (not phone)
        // Phone login is handled in customer login page
        return ['email' => $login, 'password' => $password];
    }
    
    /**
     * Validate the user login request.
     */
    protected function validateLogin(\Illuminate\Http\Request $request)
    {
        $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'Email is required.',
            'email.email' => 'Please enter a valid email address.',
            'password.required' => 'Password is required.',
        ]);
    }

    /**
     * Show the application's login form.
     *
     * @return \Illuminate\View\View
     */
    public function showLoginForm()
    {
        // An account that may not use the dashboard is logged out first
        if (Auth::guard('admin')->check()) {
            Auth::guard('admin')->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }
        
        // Check which login view exists
        if (view()->exists('backEnd.auth.login')) {
            return view('backEnd.auth.login');
        }
        
        if (view()->exists('admin.login')) {
            return view('admin.login');
        }
        
        // Default fallback
        return view('backEnd.auth.login'); 
    }
    
    /**
     * Alias for showLoginForm (for compatibility)
     */
    public function loginForm()
    {
        return $this->showLoginForm();
    }
}