<?php

namespace App\Access;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Ends the other logins of a dashboard account when its password changes: the session remembers
 * which password it logged in with, and AdminMiddleware compares. "Remember me" cookies stop
 * working too. Whoever changes their own password stays logged in where they did it.
 */
class AdminLoginStamp
{
    private const KEY = 'admin.stamp';

    /** False when the password changed after this session began. */
    public static function holds(Request $request, User $user): bool
    {
        [$id, $stamp] = $request->session()->get(self::KEY, [null, null]);
        if ($id !== $user->getKey()) {
            self::put($request, $user);

            return true;
        }

        return hash_equals($stamp, self::of($user));
    }

    public static function put(Request $request, User $user): void
    {
        $request->session()->put(self::KEY, [$user->getKey(), self::of($user)]);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }

    /** User::saving */
    public static function passwordChanges(User $user): void
    {
        if ($user->exists && $user->isDirty('password')) {
            $user->setRememberToken(Str::random(60));
        }
    }

    /** User::saved */
    public static function passwordChanged(User $user): void
    {
        $request = request();
        if ($user->wasChanged('password') && $request->hasSession() && Auth::guard('admin')->hasUser() && Auth::guard('admin')->user()->is($user)) {
            self::put($request, $user);
        }
    }

    private static function of(User $user): string
    {
        return hash_hmac('sha256', $user->getKey().'|'.$user->password, (string) config('app.key'));
    }
}
