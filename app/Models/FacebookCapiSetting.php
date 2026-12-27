<?php

namespace App\Models;

use App\Casts\EncryptedOrPlain;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FacebookCapiSetting extends Model
{
    use HasFactory;

    protected $guarded = [];

    // Stored encrypted (App\Platform\SecretColumns).
    protected $casts = [
        'access_token' => EncryptedOrPlain::class,
    ];
}

