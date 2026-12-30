<?php

namespace App\Platform;

use App\Mail\PasswordLinkMail;
use App\Models\Platform\Invitation;
use App\Models\Platform\Merchant;
use App\Models\Platform\PlatformUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * One-time links with which a person chooses their own password: new system accounts, store
 * owners, and anybody who lost a password. Only a hash of the link is stored, a new link
 * replaces the older one, and it stops working after three days, when it is used, or when the
 * account has another email by now (for system accounts also another password: PlatformUser).
 */
class Invitations
{
    public const HOURS = 72;

    public function __construct(private readonly MerchantContext $merchants, private readonly Activity $activity)
    {
    }

    public function forSystemUser(PlatformUser $user, ?PlatformUser $by = null): string
    {
        $token = $this->create(['platform_user_id' => $user->getKey(), 'email' => $user->email], $by);

        return Platform::url((string) Platform::panelHost(), "/system/invitation/{$token}");
    }

    public function forStoreUser(Merchant $merchant, int $userId, string $email, ?PlatformUser $by = null): string
    {
        $token = $this->create(['merchant_id' => $merchant->getKey(), 'store_user_id' => $userId, 'email' => $email], $by);

        return Platform::url((string) $merchant->linkHost(), "/admin/invitation/{$token}");
    }

    /** A link that still works: for the panel (no store given) or for one store. */
    public function find(string $token, ?Merchant $merchant = null): ?Invitation
    {
        $invitation = Invitation::where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())
            ->when($merchant, fn ($query) => $query->where('merchant_id', $merchant->getKey()), fn ($query) => $query->whereNotNull('platform_user_id'))
            ->first();
        if ($invitation && $merchant) {
            $email = User::on($this->merchants->connectionFor($merchant))->whereKey($invitation->store_user_id)->value('email');

            return strcasecmp((string) $email, $invitation->email) === 0 ? $invitation : null;
        }

        return $invitation;
    }

    /** False when somebody else used the link a moment earlier. */
    public function accept(Invitation $invitation, string $password): bool
    {
        return DB::connection('platform')->transaction(function () use ($invitation, $password) {
            if (Invitation::whereKey($invitation->getKey())->whereNull('used_at')->update(['used_at' => now()]) !== 1) {
                return false;
            }
            if ($invitation->platform_user_id) {
                $invitation->platformUser->forceFill(['password' => $password])->save();
                $this->activity->record('system.password_set', null, $invitation->email);
            } else {
                User::on($this->merchants->connectionFor($invitation->merchant))->findOrFail($invitation->store_user_id)
                    ->forceFill(['password' => Hash::make($password)])->save();
                $this->activity->record('staff.password_set', $invitation->merchant, $invitation->email);
            }

            return true;
        });
    }

    /** Emails a link; false when that failed (the reason is in the error log). */
    public function mail(string $link, string $email, string $for): bool
    {
        try {
            PlatformMail::send($email, new PasswordLinkMail($link, $for));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function create(array $for, ?PlatformUser $by): string
    {
        $token = Str::random(48);
        DB::connection('platform')->transaction(function () use ($for, $by, $token) {
            Invitation::where(array_diff_key($for, ['email' => 0]))->whereNull('used_at')->delete();
            Invitation::create($for + ['token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(self::HOURS), 'created_by' => $by?->getKey()]);
        });

        return $token;
    }
}
