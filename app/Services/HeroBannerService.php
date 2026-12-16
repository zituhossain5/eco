<?php

namespace App\Services;

use App\Models\Banner;
use App\Models\BannerCategory;
use Illuminate\Support\Facades\Schema;

class HeroBannerService
{
    public function active(string $placementKey): ?Banner
    {
        if (! in_array($placementKey, [BannerCategory::HERO_TOP, BannerCategory::HERO_BOTTOM], true)) {
            return null;
        }

        if (! Schema::hasColumn('banner_categories', 'placement_key')) {
            return null;
        }

        return Banner::query()
            ->where('status', 1)
            ->whereHas('category', fn ($query) => $query->where('placement_key', $placementKey))
            ->latest('id')
            ->get(['id', 'category_id', 'image', 'image_alt', 'title', 'link'])
            ->first(fn (Banner $banner) => $banner->media() !== null);
    }
}
