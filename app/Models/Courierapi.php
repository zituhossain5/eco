<?php

namespace App\Models;

use App\Casts\EncryptedOrPlain;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Courierapi extends Model
{
    use HasFactory;
    protected $guarded = [];

    // Credentials are stored encrypted (App\Platform\SecretColumns).
    protected $casts = [
        'api_key' => EncryptedOrPlain::class,
        'secret_key' => EncryptedOrPlain::class,
        'client_secret' => EncryptedOrPlain::class,
        'password' => EncryptedOrPlain::class,
        'token' => EncryptedOrPlain::class,
    ];
}
