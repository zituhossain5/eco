<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GeneralSetting extends Model
{
    use HasFactory;
    protected $guarded = [];

    public static function current(): ?self
    {
        return static::where('status', 1)->latest('id')->first() ?? static::latest('id')->first();
    }
}
