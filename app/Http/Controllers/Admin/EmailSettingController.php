<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use Illuminate\Http\Request;

/**
 * Mail server of the current store, saved in its own database (store_settings),
 * no longer written into the shared .env file. The password is stored encrypted
 * and never sent back to the browser: leaving the field blank keeps it.
 */
class EmailSettingController extends Controller
{
    /** Form field => store setting key. */
    private const FIELDS = [
        'MAIL_MAILER' => 'mail_mailer',
        'MAIL_HOST' => 'mail_host',
        'MAIL_PORT' => 'mail_port',
        'MAIL_USERNAME' => 'mail_username',
        'MAIL_PASSWORD' => 'mail_password',
        'MAIL_ENCRYPTION' => 'mail_encryption',
        'MAIL_FROM_ADDRESS' => 'mail_from_address',
        'MAIL_FROM_NAME' => 'mail_from_name',
    ];

    public function index()
    {
        $current = $this->currentValues();
        $mail = [];
        foreach (self::FIELDS as $field => $key) {
            $mail[$field] = $key === 'mail_password' ? '' : $current[$key];
        }

        return view('backEnd.email_setting.index', [
            'mail' => $mail,
            'passwordSaved' => filled($current['mail_password']),
        ]);
    }

    public function update(Request $request)
    {
        $passwordSaved = filled($this->currentValues()['mail_password']);

        $data = $request->validate([
            'MAIL_MAILER' => 'required|string',
            'MAIL_HOST' => 'required|string',
            'MAIL_PORT' => 'required|string',
            'MAIL_USERNAME' => 'required|string',
            'MAIL_PASSWORD' => ($passwordSaved ? 'nullable' : 'required').'|string',
            'MAIL_ENCRYPTION' => 'required|string',
            'MAIL_FROM_ADDRESS' => 'required|email',
            'MAIL_FROM_NAME' => 'required|string',
        ]);

        foreach (self::FIELDS as $field => $key) {
            $value = isset($data[$field]) ? trim((string) $data[$field]) : '';
            if ($key === 'mail_password' && $value === '') {
                continue; // blank = keep the saved password
            }
            StoreSetting::put($key, $value);
        }

        return redirect()->back()->with('success', '✅ Email settings updated successfully!');
    }

    /**
     * Saved values of this store. While the site runs as one store, anything not
     * saved yet shows what .env still provides, as before.
     */
    private function currentValues(): array
    {
        $saved = StoreSetting::mailSettings();
        if (config('platform.enabled')) {
            return $saved;
        }

        $fromEnv = [
            'mail_mailer' => config('mail.default'),
            'mail_host' => config('mail.mailers.smtp.host'),
            'mail_port' => config('mail.mailers.smtp.port'),
            'mail_username' => config('mail.mailers.smtp.username'),
            'mail_password' => config('mail.mailers.smtp.password'),
            'mail_encryption' => config('mail.mailers.smtp.encryption'),
            'mail_from_address' => config('mail.from.address'),
            'mail_from_name' => config('mail.from.name'),
        ];

        return array_map(fn ($key) => $saved[$key] ?? $fromEnv[$key], array_combine(array_keys($saved), array_keys($saved)));
    }
}
