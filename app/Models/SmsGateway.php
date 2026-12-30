<?php

namespace App\Models;

use App\Casts\EncryptedOrPlain;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsGateway extends Model
{
    use HasFactory;
    protected $guarded = [];

    // Credentials are stored encrypted (App\Platform\SecretColumns).
    protected $casts = [
        'api_key' => EncryptedOrPlain::class,
        'auth_value' => EncryptedOrPlain::class,
        'password_g' => EncryptedOrPlain::class,
    ];
}
