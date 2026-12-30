<?php

namespace App\Platform;

use App\Access\SystemPermissions;
use App\Models\Platform\PlatformUser;
use Illuminate\Support\Facades\DB;

/** Makes and changes system accounts, and keeps at least one active system admin. */
class SystemAccounts
{
    public function __construct(private readonly Activity $activity, private readonly PanelLogin $login)
    {
    }

    /** Without a password: the person chooses one with a link (Invitations). */
    public function create(string $name, string $email, string $role, array $permissions): PlatformUser
    {
        return DB::connection('platform')->transaction(function () use ($name, $email, $role, $permissions) {
            $user = (new PlatformUser)->forceFill([
                'name' => $name, 'email' => mb_strtolower($email), 'role' => $role,
                'permissions' => $this->permissions($role, $permissions), 'is_active' => true,
            ]);
            $user->save();
            $this->activity->record('system.created', null, $user->email, new: $user->only(['name', 'role', 'permissions']));

            return $user;
        });
    }

    /** @param array{name?: string, email?: string, role?: string, permissions?: list<string>, is_active?: bool} $changes */
    public function update(PlatformUser $user, array $changes, PlatformUser $by): void
    {
        DB::connection('platform')->transaction(function () use ($user, $changes, $by) {
            // Everybody who changes system accounts waits here, so two admins cannot switch each other off.
            $admins = PlatformUser::where('role', 'admin')->where('is_active', true)->lockForUpdate()->get();
            $user = PlatformUser::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            if (isset($changes['email'])) {
                $changes['email'] = mb_strtolower($changes['email']);
            }
            $role = $changes['role'] ?? $user->role;
            $changes['permissions'] = $this->permissions($role, $changes['permissions'] ?? $user->permissions ?? []);
            $changes = array_filter($changes, fn ($value, $key) => $value !== $user->{$key}, ARRAY_FILTER_USE_BOTH);

            $losesAccess = array_key_exists('role', $changes) || ($changes['is_active'] ?? true) === false;
            if ($losesAccess && $user->is($by)) {
                throw new PlatformProblem('You cannot change your own role or switch yourself off. Ask another system admin.');
            }
            if ($losesAccess && $admins->contains($user) && $admins->count() < 2) {
                throw new PlatformProblem('This is the last active system admin.');
            }
            if ($changes === []) {
                return;
            }

            $old = $user->only(array_keys($changes));
            $subject = $user->email;
            $user->forceFill($changes)->save();
            $this->activity->record('system.updated', null, $subject, $old, $changes);
        });
    }

    public function resetTwoFactor(PlatformUser $user, PlatformUser $by): void
    {
        if ($user->is($by)) {
            throw new PlatformProblem('Ask another system admin to reset your own second step.');
        }
        DB::connection('platform')->transaction(function () use ($user) {
            $this->login->resetTwoFactor($user);
            $this->activity->record('system.two_factor_reset', null, $user->email);
        });
    }

    /** An admin has everything, so nothing is kept for one. */
    private function permissions(string $role, array $ticked): array
    {
        return $role === 'admin' ? [] : array_values(array_intersect(SystemPermissions::staffNames(), $ticked));
    }
}
