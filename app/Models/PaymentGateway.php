<?php

namespace App\Models;

use App\Casts\EncryptedOrPlain;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    use HasFactory;
     protected $guarded = [];

    // Credentials are stored encrypted (App\Platform\SecretColumns).
    protected $casts = [
        'app_key' => EncryptedOrPlain::class,
        'app_secret' => EncryptedOrPlain::class,
        'password' => EncryptedOrPlain::class,
    ];

    /**
     * UddoktaPay API key and URL of the current store: its uddoktapay row (saved on the
     * Payment Gateway page). .env is only a fallback while the site runs as one store.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function uddoktaPayCredentials(): array
    {
        $row = static::where('type', 'uddoktapay')->first();
        if ($row && filled($row->app_key)) {
            return [$row->app_key, $row->base_url];
        }

        return [
            \App\Platform\Platform::envFallback(config('services.uddoktapay.api_key')),
            \App\Platform\Platform::envFallback(config('services.uddoktapay.api_url')),
        ];
    }
}
