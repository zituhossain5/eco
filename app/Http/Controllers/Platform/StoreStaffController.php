<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\Merchant;
use App\Models\User;
use App\Platform\Activity;
use App\Platform\Invitations;
use App\Platform\StoreAccounts;
use App\Subscriptions\StoreStatus;
use Illuminate\Http\Request;

/**
 * The dashboard accounts of one store. Who may enter a store is decided by a system admin only:
 * system staff with "Create and edit stores" can send a password link, not add themselves.
 */
class StoreStaffController extends PanelController
{
    public function __construct(private readonly StoreAccounts $accounts, private readonly Invitations $invitations, private readonly Activity $activity)
    {
    }

    public function index(Merchant $merchant)
    {
        return view('platform.stores.staff', [
            'status' => StoreStatus::of($merchant),
            'users' => rescue(fn () => $this->accounts->all($merchant)),
            'roles' => rescue(fn () => $this->accounts->roles($merchant), collect()),
        ]);
    }

    public function store(Request $request, Merchant $merchant)
    {
        abort_unless($this->me()->isAdmin(), 403);
        $input = $request->validate(['name' => 'required|string|max:255', 'email' => 'required|string|email|max:191', 'role_id' => 'required|integer']);
        $user = $this->guarded(fn () => $this->accounts->add($merchant, $input['name'], $input['email'], (int) $input['role_id']));

        return $this->sendLink($merchant, $user, 'The account is made.');
    }

    public function update(Request $request, Merchant $merchant, int $user)
    {
        abort_unless($this->me()->isAdmin(), 403);
        $input = $request->validate(['role_id' => 'required|integer', 'active' => 'required|boolean']);
        $this->guarded(fn () => $this->accounts->update($merchant, $this->accounts->find($merchant, $user), (int) $input['role_id'], (bool) $input['active']));

        return redirect()->route('platform.stores.staff', $merchant)->with('success', 'Saved.');
    }

    public function link(Merchant $merchant, int $user)
    {
        $account = $this->accounts->find($merchant, $user);
        $this->activity->record('staff.link_sent', $merchant, $account->email);

        return $this->sendLink($merchant, $account, 'A new password link is made; older links no longer work.');
    }

    private function sendLink(Merchant $merchant, User $user, string $done)
    {
        $link = $this->invitations->forStoreUser($merchant, $user->getKey(), $user->email, $this->me());

        return $this->withLink(redirect()->route('platform.stores.staff', $merchant), $done, $link, $user->email, $merchant->name);
    }
}
