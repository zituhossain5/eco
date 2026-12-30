<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\PlatformUser;
use App\Platform\Activity;
use App\Platform\PanelLogin;
use App\Support\Totp;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Second step: a code of the authenticator app. The first login sets the app up. */
class TwoFactorController extends Controller
{
    public function __construct(private readonly PanelLogin $login, private readonly Activity $activity)
    {
    }

    public function show(Request $request)
    {
        return $this->forPending($request, true, fn () => view('platform.auth.two-factor'));
    }

    public function store(Request $request)
    {
        return $this->forPending($request, true, function (PlatformUser $user) use ($request) {
            $this->tryCode($request, $user, fn (string $code) => $this->login->checkCode($user, $code));
            $this->login->finish($request, $user);

            return redirect()->route('platform.overview');
        });
    }

    public function setup(Request $request)
    {
        return $this->forPending($request, false, function (PlatformUser $user) {
            $secret = $this->login->setupSecret($user);

            return view('platform.auth.two-factor-setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email, config('platform.domain'))]);
        });
    }

    public function confirm(Request $request)
    {
        return $this->forPending($request, false, function (PlatformUser $user) use ($request) {
            $this->tryCode($request, $user, fn (string $code) => $this->login->confirmSetup($user, $code));
            $codes = $this->login->newRecoveryCodes($user);
            $this->login->finish($request, $user);

            return redirect()->route('platform.account')->with('recovery_codes', $codes);
        });
    }

    /** Only for somebody who just gave the right password, and only the step this account is at. */
    private function forPending(Request $request, bool $hasTwoFactor, Closure $page)
    {
        $user = $this->login->pending($request);

        return match (true) {
            $user === null => redirect()->route('platform.login'),
            $user->hasTwoFactor() !== $hasTwoFactor => $this->otherStep($user),
            default => $page($user),
        };
    }

    private function otherStep(PlatformUser $user): RedirectResponse
    {
        return redirect()->route($user->hasTwoFactor() ? 'platform.two-factor' : 'platform.two-factor.setup');
    }

    private function tryCode(Request $request, PlatformUser $user, Closure $check): void
    {
        $code = $request->validate(['code' => 'required|string|max:20'])['code'];
        // Counted per account, not per visit, so typing the password again gives no new tries.
        $key = 'panel-code:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Please wait '.ceil(RateLimiter::availableIn($key) / 60).' minutes.']);
        }
        if (! $check($code)) {
            RateLimiter::hit($key, 900);
            $this->activity->record('system.code_failed', null, $user->email);
            throw ValidationException::withMessages(['code' => 'This code is not correct or was already used. Wait for the next code and try again.']);
        }
        RateLimiter::clear($key);
    }
}
