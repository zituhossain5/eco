<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Key/value settings of the current store, in its own database. They replace
 * values that used to be written into the shared .env file. Secret keys are
 * stored encrypted and never shown back in a form.
 */
class StoreSetting extends Model
{
    protected $guarded = ['id'];

    public const MAIL_KEYS = [
        'mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_password',
        'mail_encryption', 'mail_from_address', 'mail_from_name',
    ];

    public const SECRET_KEYS = ['mail_password', 'pathao_webhook_secret'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::query()->where('key', $key)->value('value');
        if ($value === null || $value === '') {
            return $default;
        }

        return in_array($key, self::SECRET_KEYS, true) ? Crypt::decryptString($value) : $value;
    }

    public static function put(string $key, ?string $value): void
    {
        if ($value !== null && $value !== '' && in_array($key, self::SECRET_KEYS, true)) {
            $value = Crypt::encryptString($value);
        }
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** All mail settings of this store, decrypted; missing keys are null. */
    public static function mailSettings(): array
    {
        $saved = static::query()->whereIn('key', self::MAIL_KEYS)->pluck('value', 'key')->all();
        $settings = [];
        foreach (self::MAIL_KEYS as $key) {
            $value = $saved[$key] ?? null;
            $settings[$key] = ($value !== null && $value !== '' && in_array($key, self::SECRET_KEYS, true)) ? Crypt::decryptString($value) : ($value === '' ? null : $value);
        }

        return $settings;
    }

    /**
     * Points Laravel's mail config at this store's settings. Platform off: saved
     * values win and anything unsaved stays as in .env (as before). Platform on:
     * nothing comes from .env; a store without a mail server logs mail instead.
     */
    public static function applyMailConfig(): void
    {
        $settings = rescue(fn () => static::mailSettings(), [], false);
        $enabled = (bool) config('platform.enabled');

        if ($enabled && blank($settings['mail_host'] ?? null)) {
            config([
                'mail.default' => 'log',
                'mail.mailers.smtp.host' => null,
                'mail.mailers.smtp.username' => null,
                'mail.mailers.smtp.password' => null,
                'mail.from.address' => $settings['mail_from_address'] ?? null,
                'mail.from.name' => $settings['mail_from_name'] ?? config('app.name'),
            ]);

            return;
        }

        $map = [
            'mail_mailer' => 'mail.default',
            'mail_host' => 'mail.mailers.smtp.host',
            'mail_port' => 'mail.mailers.smtp.port',
            'mail_username' => 'mail.mailers.smtp.username',
            'mail_password' => 'mail.mailers.smtp.password',
            'mail_encryption' => 'mail.mailers.smtp.encryption',
            'mail_from_address' => 'mail.from.address',
            'mail_from_name' => 'mail.from.name',
        ];
        foreach ($map as $key => $configKey) {
            $value = $settings[$key] ?? null;
            if ($key === 'mail_encryption' && $value === 'null') {
                $value = null;
            }
            if ($enabled || filled($value)) {
                config([$configKey => $value]);
            }
        }
    }

    /**
     * Header value Pathao expects back on its webhook. It is Pathao's fixed integration value, the
     * same for every merchant, so a store without its own setting uses the config value even with
     * the platform on.
     */
    public static function pathaoWebhookSecret(): ?string
    {
        $saved = rescue(fn () => static::get('pathao_webhook_secret'), null, false);

        return $saved ?: config('courier_tracking.pathao_integration_header');
    }
}
