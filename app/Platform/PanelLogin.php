<?php

namespace App\Platform;

use App\Http\Middleware\PanelAccess;
use App\Models\Platform\PlatformUser;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The two steps into the system admin panel. After the password only the account's id waits in
 * the session, for ten minutes; nobody is logged in until the second step is done as well.
 */
class PanelLogin
{
    private const PENDING = 'panel.pending';

    private const PENDING_MINUTES = 10;

    public function __construct(private readonly Activity $activity)
    {
    }

    public function checkPassword(string $email, string $password): ?PlatformUser
    {
        $user = PlatformUser::where('email', mb_strtolower(trim($email)))->first();
        // An unknown email takes as long as a wrong password.
        $correct = $user?->password ? Hash::check($password, $user->password) : Hash::make($password) === '';

        return $correct && $user->is_active ? $user : null;
    }

    public function begin(Request $request, PlatformUser $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::PENDING, ['id' => $user->getKey(), 'stamp' => $this->passwordStamp($user), 'at' => now()->getTimestamp()]);
    }

    /** Who gave the right password a moment ago, if nothing about the account changed since. */
    public function pending(Request $request): ?PlatformUser
    {
        $pending = $request->session()->get(self::PENDING);
        if (! $pending || $pending['at'] < now()->subMinutes(self::PENDING_MINUTES)->getTimestamp()) {
            return null;
        }
        $user = PlatformUser::find($pending['id']);

        return $user && $user->is_active && hash_equals($pending['stamp'], $this->passwordStamp($user)) ? $user : null;
    }

    /** A code of the authenticator app or one recovery code; each works once. */
    public function checkCode(PlatformUser $user, string $code): bool
    {
        return DB::connection('platform')->transaction(function () use ($user, $code) {
            $fresh = PlatformUser::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if (! $fresh->hasTwoFactor()) {
                return false;
            }
            $step = Totp::verify($fresh->two_factor_secret, $code, $fresh->two_factor_last_step);
            if ($step !== null) {
                $fresh->forceFill(['two_factor_last_step' => $step])->save();

                return true;
            }

            $codes = $fresh->two_factor_recovery_codes ?? [];
            $hash = $this->recoveryHash($code);
            if (! in_array($hash, $codes, true)) {
                return false;
            }
            $fresh->forceFill(['two_factor_recovery_codes' => array_values(array_diff($codes, [$hash]))])->save();

            return true;
        });
    }

    /** The key shown while setting up; it counts only after the first right code. */
    public function setupSecret(PlatformUser $user): string
    {
        if ($user->two_factor_secret === null) {
            $user->forceFill(['two_factor_secret' => Totp::secret()])->save();
        }

        return $user->two_factor_secret;
    }

    public function confirmSetup(PlatformUser $user, string $code): bool
    {
        $step = $user->two_factor_secret === null || $user->hasTwoFactor() ? null : Totp::verify($user->two_factor_secret, $code);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();

        return true;
    }

    /** @return list<string> eight new recovery codes; only their hashes are stored */
    public function newRecoveryCodes(PlatformUser $user): array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->recoveryHash(...), $codes)])->save();

        return $codes;
    }

    /** Lost phone: the next login sets up the second step again, and older logins end. */
    public function resetTwoFactor(PlatformUser $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'two_factor_recovery_codes' => null,
        ])->save();
    }

    public function finish(Request $request, PlatformUser $user): void
    {
        $user->refresh()->forceFill(['last_login_at' => now()])->save();
        $request->session()->forget(self::PENDING);
        Auth::guard('platform')->login($user);
        $this->remember($request, $user);
        $this->activity->record('system.login', null, $user->email, actor: $user);
    }

    /** After a login and after changing one's own password: this session stays, others end. */
    public function remember(Request $request, PlatformUser $user): void
    {
        $request->session()->put(PanelAccess::STAMP, $user->loginStamp());
    }

    private function passwordStamp(PlatformUser $user): string
    {
        return hash('sha256', (string) $user->password);
    }

    private function recoveryHash(string $code): string
    {
        return hash('sha256', mb_strtolower(preg_replace('/\s+/', '', $code)));
    }
}
