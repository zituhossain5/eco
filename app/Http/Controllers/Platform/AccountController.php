<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Platform\PanelLogin;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** A system account's own password and recovery codes. */
class AccountController extends Controller
{
    public function show(Request $request)
    {
        return view('platform.account.show', ['user' => $request->user('platform'), 'newCodes' => $request->session()->get('recovery_codes')]);
    }

    public function password(Request $request, PanelLogin $login)
    {
        $input = $request->validate([
            'current_password' => 'required|current_password:platform',
            'password' => ['required', 'string', Password::min(10), 'max:72', 'confirmed'],
        ], ['current_password.current_password' => 'This is not your current password.']);

        $user = $request->user('platform');
        $user->forceFill(['password' => $input['password']])->save();
        $login->remember($request, $user);

        return redirect()->route('platform.account')->with('success', 'Your password is changed. You are logged out everywhere else.');
    }

    public function recoveryCodes(Request $request, PanelLogin $login)
    {
        $request->validateWithBag('codes', ['current_password' => 'required|current_password:platform'], ['current_password.current_password' => 'This is not your current password.']);

        return redirect()->route('platform.account')->with('recovery_codes', $login->newRecoveryCodes($request->user('platform')));
    }
}
