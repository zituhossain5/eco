<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Courierapi extends Model
{
    use HasFactory;
    protected $guarded = [];

    // Credentials are stored encrypted (App\Platform\SecretColumns).
    protected $casts = [
        'api_key' => 'encrypted',
        'secret_key' => 'encrypted',
        'client_secret' => 'encrypted',
        'password' => 'encrypted',
        'token' => 'encrypted',
    ];
}
