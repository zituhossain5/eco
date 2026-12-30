<?php

namespace App\Platform;

use App\Access\AccessControl;
use App\Models\Platform\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

/**
 * One-time links for the staff of the current store, so everybody chooses their own password.
 * The link is emailed. Only the store owner may also copy it; other staff hear whether the
 * email went out, so that they cannot log in as somebody else with it.
 */
class StaffInvites
{
    public function __construct(private readonly MerchantContext $merchants, private readonly Invitations $invitations, private readonly AccessControl $access)
    {
    }

    /** One-time links are kept in the platform database. Without it a password is typed on the form. */
    public function enabled(): bool
    {
        return $this->merchants->current() !== null;
    }

    public function send(RedirectResponse $response, string $done, User $user, User $by): RedirectResponse
    {
        $store = $this->merchants->current();
        $link = $this->invitations->forStoreUser($store, $user->getKey(), $user->email);
        if ($owner = $this->access->isOwner($by)) {
            $response->with('link', $link);
        }

        return $this->invitations->mail($link, $user->email, $store->name)
            ? $response->with('success', "{$done} We emailed {$user->email} a link to choose a password.")
            : $response->with('warning', "{$done} The email to {$user->email} could not be sent. ".($owner ? 'Copy the link on this page and send it yourself.' : 'Ask the store owner to send the link.'));
    }

    /**
     * @param  Collection<int, User>  $users
     * @return list<int> ids of those who still have a working link they did not use
     */
    public function waiting(Collection $users): array
    {
        if (! $this->enabled()) {
            return [];
        }
        $emails = Invitation::where('merchant_id', $this->merchants->current()->getKey())
            ->whereNull('used_at')->where('expires_at', '>', now())->pluck('email', 'store_user_id');

        return $users->filter(fn (User $user) => strcasecmp((string) $emails->get($user->getKey()), $user->email) === 0)->modelKeys();
    }
}
