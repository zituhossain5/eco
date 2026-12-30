<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Platform\Invitations;
use Illuminate\Http\Request;

/** The page behind a one-time link: a system account chooses its password. */
class InvitationController extends Controller
{
    public function __construct(private readonly Invitations $invitations)
    {
    }

    public function show(string $token)
    {
        return view('platform.auth.invitation', ['invitation' => $this->invitations->find($token) ?? abort(404), 'token' => $token]);
    }

    public function store(Request $request, string $token)
    {
        $invitation = $this->invitations->find($token) ?? abort(404);
        $password = $request->validate(['password' => 'required|string|min:10|max:72|confirmed'])['password'];
        abort_unless($this->invitations->accept($invitation, $password), 404);

        return redirect()->route('platform.login')->with('success', 'Your password is saved. You can log in now.');
    }
}
