<?php

namespace App\Models\Platform;

use App\Access\SystemPermissions;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A system admin or system staff account of the platform itself. It lives in the platform
 * database and logs in through the "platform" guard, so no store form or role can make one.
 * Role, permissions, status and the second login step are never mass assignable.
 */
class PlatformUser extends Authenticatable
{
    protected $connection = 'platform';

    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'];

    protected $casts = [
        'password' => 'hashed', 'permissions' => 'array', 'is_active' => 'boolean', 'last_login_at' => 'datetime',
        'two_factor_secret' => 'encrypted', 'two_factor_confirmed_at' => 'datetime', 'two_factor_last_step' => 'integer', 'two_factor_recovery_codes' => 'array',
    ];

    /** What was given out under the old email, password or second step stops working. */
    protected static function booted(): void
    {
        static::updated(function (self $user) {
            if ($user->wasChanged(['email', 'password'])) {
                Invitation::where('platform_user_id', $user->getKey())->whereNull('used_at')->delete();
            }
            if ($user->wasChanged(['password', 'two_factor_secret'])) {
                SupportLogin::where('platform_user_id', $user->getKey())->whereNull('ended_at')->update(['ended_at' => now()]);
            }
        });
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Called for every can() check (AuthServiceProvider). */
    public function allows(string $permission): bool
    {
        if (! $this->is_active || ! SystemPermissions::has($permission)) {
            return false;
        }

        return $this->isAdmin()
            || (! SystemPermissions::isAdminOnly($permission) && in_array($permission, $this->permissions ?? [], true));
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Kept in the session at login and compared on every request (PanelAccess): a new password
     * or a new second step ends every other login of this account.
     */
    public function loginStamp(): string
    {
        return hash_hmac('sha256', $this->getKey().'|'.$this->password.'|'.$this->two_factor_secret, (string) config('app.key'));
    }
}
