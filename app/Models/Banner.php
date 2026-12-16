<?php

namespace App\Models;

use App\Support\BannerImage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Banner extends Model
{
    use HasFactory;
    protected $guarded = [];
    public const HOMEPAGE_CACHE_KEY = 'frontend_homepage_v5';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::HOMEPAGE_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::HOMEPAGE_CACHE_KEY));
    }
    public function category()
    {
        return $this->hasOne(BannerCategory::class,'id','category_id')->select('id','name');
    }

    public function media(): ?BannerImage
    {
        return BannerImage::find($this->image);
    }

    public function destination(): ?string
    {
        $link = trim((string) $this->link);

        return $link !== '#' && self::allowsDestination($link) ? $link : null;
    }

    public static function allowsDestination(string $link): bool
    {
        return $link !== '' && ! str_starts_with($link, '//') && ! str_contains($link, '\\')
            && ! preg_match('/[\x00-\x1F\x7F]/', $link)
            && (! preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) || preg_match('#^https?://#i', $link));
    }
}
