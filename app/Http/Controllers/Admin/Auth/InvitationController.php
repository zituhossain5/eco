<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Platform\Invitation;
use App\Platform\Invitations;
use App\Platform\MerchantContext;
use Illuminate\Http\Request;

/** The page behind a one-time link from the system admin: a store account chooses its password. */
class InvitationController extends Controller
{
    public function __construct(private readonly Invitations $invitations, private readonly MerchantContext $merchants)
    {
    }

    public function show(string $token)
    {
        return response()->view('backEnd.auth.passwords.invitation', ['invitation' => $this->find($token), 'token' => $token])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin']);
    }

    public function store(Request $request, string $token)
    {
        $invitation = $this->find($token);
        $password = $request->validate(['password' => 'required|string|min:8|max:72|confirmed'])['password'];
        abort_unless($this->invitations->accept($invitation, $password), 404);

        return redirect()->route('login')->with('success', 'Your password is saved. You can log in now.');
    }

    /** Only a link made for this store. */
    private function find(string $token): Invitation
    {
        $merchant = $this->merchants->current() ?? abort(404);

        return $this->invitations->find($token, $merchant) ?? abort(404);
    }
}
