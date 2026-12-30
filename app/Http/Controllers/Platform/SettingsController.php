<?php

namespace App\Http\Controllers\Platform;

use App\Platform\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class SettingsController extends PanelController
{
    public function edit()
    {
        return view('platform.settings', ['fields' => PlatformSettings::FIELDS, 'values' => PlatformSettings::all(), 'mailReady' => filled(config('mail.mailers.platform.host'))]);
    }

    public function update(Request $request, PlatformSettings $settings)
    {
        $input = $request->validate([
            'pay_to.bkash' => 'nullable|string|max:100', 'pay_to.nagad' => 'nullable|string|max:100', 'pay_to.bank' => 'nullable|string|max:1000',
            'support.phone' => 'nullable|string|max:50', 'support.email' => 'nullable|email|max:191',
        ], [], array_map('strtolower', PlatformSettings::FIELDS));
        $settings->save(Arr::dot($input));

        return redirect()->route('platform.settings')->with('success', 'Saved. Store owners see it on My Subscription.');
    }
}
