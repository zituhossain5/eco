<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FacebookCapiSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Toastr;

class FacebookCapiSettingController extends Controller
{
    /**
     * Show edit form (single settings row).
     */
    public function edit()
    {
        $setting = FacebookCapiSetting::first();

        if (!$setting) {
            $setting = new FacebookCapiSetting([
                'status' => 1,
            ]);
        }

        return view('backEnd.settings.facebook_capi', compact('setting'));
    }

    /**
     * Save / update Facebook CAPI credentials.
     */
    public function update(Request $request)
    {
        $setting = FacebookCapiSetting::first();

        $request->validate([
            'pixel_id'        => 'required|string|max:255',
            // The saved token is never shown; a blank field keeps it.
            'access_token'    => filled($setting?->access_token) ? 'nullable|string' : 'required|string',
            'test_event_code' => 'nullable|string|max:255',
            'status'          => 'nullable|boolean',
        ]);

        $data = [
            'pixel_id'        => $request->pixel_id,
            'access_token'    => filled($request->access_token) ? $request->access_token : $setting?->access_token,
            'test_event_code' => $request->test_event_code,
            'status'          => $request->has('status') ? 1 : 0,
        ];

        // Only one record exists
        if ($setting) {
            $setting->update($data);
        } else {
            FacebookCapiSetting::create($data);
        }

        // Clear cache so new settings are loaded immediately
        Cache::forget('facebook_capi_settings');

        Toastr::success('Facebook Conversion API settings updated successfully', 'Success');

        return redirect()->route('admin.facebook_capi.edit');
    }
}

