<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Platform\Activity;
use App\Platform\PanelLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** First step: email and password. */
class LoginController extends Controller
{
    public function show()
    {
        return Auth::guard('platform')->check() ? redirect()->route('platform.overview') : view('platform.auth.login');
    }

    public function store(Request $request, PanelLogin $login, Activity $activity)
    {
        $input = $request->validate(['email' => 'required|string|email|max:191', 'password' => 'required|string|max:200']);

        // [key, tries, seconds]: guessing one account, and one address trying many accounts.
        $limits = [
            ['panel-login:'.Str::lower($input['email']).'|'.$request->ip(), 5, 60],
            ['panel-login-ip:'.$request->ip(), 30, 900],
        ];
        foreach ($limits as [$key, $tries]) {
            if (RateLimiter::tooManyAttempts($key, $tries)) {
                throw ValidationException::withMessages(['email' => 'Too many tries. Please wait '.RateLimiter::availableIn($key).' seconds.']);
            }
        }

        $user = $login->checkPassword($input['email'], $input['password']);
        if (! $user) {
            foreach ($limits as [$key, , $seconds]) {
                RateLimiter::hit($key, $seconds);
            }
            $activity->record('system.login_failed', null, $input['email']);
            throw ValidationException::withMessages(['email' => 'The email or password is not correct.']);
        }

        RateLimiter::clear($limits[0][0]);
        $login->begin($request, $user);

        return redirect()->route($user->hasTwoFactor() ? 'platform.two-factor' : 'platform.two-factor.setup');
    }

    public function destroy(Request $request)
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('platform.login');
    }
}
