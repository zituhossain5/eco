<?php

namespace App\Models\Platform;

use App\Access\SystemPermissions;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A system admin or system staff account of the platform itself. It lives in the platform
 * database and logs in through the "platform" guard, so no store form or role can make one.
 * Role, permissions and status are never mass assignable.
 */
class PlatformUser extends Authenticatable
{
    protected $connection = 'platform';

    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'permissions' => 'array', 'is_active' => 'boolean'];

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
}
