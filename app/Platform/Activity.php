<?php

namespace App\Platform;

use App\Models\Platform\ActivityLog;
use App\Models\Platform\Merchant;
use App\Models\Platform\PlatformUser;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the activity log: who changed what, in which store, before and after. Called inside
 * the transaction of the change itself, so a change that fails leaves no line and no change
 * goes without one.
 */
class Activity
{
    /** Every action and how the log page shows it. */
    public const LABELS = [
        'store.created' => 'Store created',
        'store.updated' => 'Store details changed',
        'store.domain_added' => 'Domain added',
        'store.domain_removed' => 'Domain removed',
        'store.domain_main' => 'Main domain changed',
        'store.access_changed' => 'Menu access changed',
        'store.suspended' => 'Store suspended',
        'store.reactivated' => 'Store opened again',
        'subscription.added' => 'Period added',
        'subscription.corrected' => 'Dates or plan changed',
        'payment.sent' => 'Payment sent',
        'payment.approved' => 'Payment approved',
        'payment.rejected' => 'Payment rejected',
        'plan.created' => 'Plan created',
        'plan.updated' => 'Plan changed',
        'staff.created' => 'Store account created',
        'staff.link_sent' => 'Store account: password link made',
        'staff.password_set' => 'Store account: password chosen with a link',
        'staff.updated' => 'Store account changed',
        'staff.password_changed' => 'Store account: password changed',
        'staff.login' => 'Store account logged in',
        'staff.login_failed' => 'Wrong login on a store dashboard',
        'role.created' => 'Role created',
        'role.updated' => 'Role changed',
        'role.deleted' => 'Role deleted',
        'support.started' => 'Logged in as merchant',
        'support.saved' => 'Saved something as merchant',
        'support.failed' => 'Tried to save something as merchant, but the page failed',
        'support.ended' => 'Left the store',
        'system.login' => 'System account logged in',
        'system.login_failed' => 'Wrong login on the system admin panel',
        'system.code_failed' => 'Right password but wrong code on the system admin panel',
        'system.created' => 'System account created',
        'system.updated' => 'System account changed',
        'system.link_sent' => 'System account: password link made',
        'system.password_set' => 'System account: password changed',
        'system.two_factor_reset' => 'System account: second step reset',
        'system.recovery_codes' => 'System account: new recovery codes',
        'settings.updated' => 'Platform settings changed',
    ];

    private const SECRET = '/password|secret|token|api_?key|_key$|otp|recovery/i';

    public function __construct(private readonly MerchantContext $merchants)
    {
    }

    /** @param ?PlatformUser $actor only where nobody is logged in yet, e.g. the login itself */
    public function record(string $action, ?Merchant $merchant = null, ?string $subject = null, array $old = [], array $new = [], ?PlatformUser $actor = null, bool $viaSupport = false): void
    {
        ActivityLog::create([
            'merchant_id' => $merchant?->getKey(),
            'action' => $action,
            'subject' => $subject === null ? null : mb_substr($subject, 0, 191),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'ip' => $this->isWeb() ? request()->ip() : null,
        ] + $this->actor($actor, $viaSupport));
    }

    /** A line about the store of this request. Without the platform there is no store and no log. */
    public function inStore(string $action, ?string $subject = null, array $old = [], array $new = []): void
    {
        if ($merchant = $this->merchants->current()) {
            $this->record($action, $merchant, $subject, $old, $new);
        }
    }

    private function actor(?PlatformUser $actor, bool $viaSupport): array
    {
        // "Log in as merchant": the person who really did it, not the store owner.
        if (! $actor && $this->merchants->current() && ($visit = app(SupportSession::class)->current())) {
            [$actor, $viaSupport] = [$visit->platformUser, true];
        }
        $person = $actor ?? ($this->merchants->isPanel() ? Auth::guard('platform')->user() : null);
        if ($person) {
            return ['via_support' => $viaSupport] + $this->who('system', $person->getKey(), $person->name);
        }
        if (! $this->isWeb()) {
            return $this->who('command', null, 'Server command');
        }

        $user = $this->merchants->current() ? Auth::guard('admin')->user() : null;

        return $user instanceof User
            ? $this->who('store', $user->getKey(), "{$user->name} ({$user->email})")
            : $this->who('guest', null, 'Not logged in');
    }

    private function who(string $type, ?int $id, string $name): array
    {
        return ['actor_type' => $type, 'actor_id' => $id, 'actor_name' => mb_substr($name, 0, 191)];
    }

    /** A command has a request object too, but no route. */
    private function isWeb(): bool
    {
        return request()->route() !== null;
    }

    private function clean(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET, $key)) {
                continue;
            }
            $clean[$key] = is_array($value) ? $this->clean($value) : $value;
        }

        return $clean;
    }
}
