<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsGateway extends Model
{
    use HasFactory;
    protected $guarded = [];

    // Credentials are stored encrypted (App\Platform\SecretColumns).
    protected $casts = [
        'api_key' => 'encrypted',
        'auth_value' => 'encrypted',
        'password_g' => 'encrypted',
    ];
}
