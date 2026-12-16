<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BannerCategory extends Model
{
    use HasFactory;
    protected $guarded = [];
    public const SLIDER = 1;

    public const HERO_TOP = 'hero_top';
    public const HERO_BOTTOM = 'hero_bottom';

}
