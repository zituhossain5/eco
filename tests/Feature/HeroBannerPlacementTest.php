<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Frontend\FrontendController;
use App\Models\Banner;
use App\Models\BannerCategory;
use App\Services\HeroBannerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HeroBannerPlacementTest extends TestCase
{
    use DatabaseTransactions;

    private string $imagePath;
    private array $uploadedPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->imagePath = 'public/uploads/banner/hero-test-'.Str::uuid().'.png';
        File::ensureDirectoryExists(base_path('public/uploads/banner'));
        UploadedFile::fake()->image('hero.png', 1, 1)->move(dirname(base_path($this->imagePath)), basename($this->imagePath));
        Cache::forget(Banner::HOMEPAGE_CACHE_KEY);
    }

    protected function tearDown(): void
    {
        File::delete([base_path($this->imagePath), base_path($this->imagePath.'.webp')]);
        foreach ($this->uploadedPaths as $path) {
            File::delete([base_path($path), base_path($path.'.webp')]);
        }
        Cache::forget(Banner::HOMEPAGE_CACHE_KEY);
        parent::tearDown();
    }

    public function test_active_hero_placements_are_selected_and_inactive_or_missing_images_are_omitted(): void
    {
        $top = $this->banner(BannerCategory::HERO_TOP, 1, 'Top campaign');
        $bottom = $this->banner(BannerCategory::HERO_BOTTOM, 1, 'Bottom campaign');
        $service = app(HeroBannerService::class);

        $this->assertSame($top->id, $service->active(BannerCategory::HERO_TOP)?->id);
        $this->assertSame($bottom->id, $service->active(BannerCategory::HERO_BOTTOM)?->id);

        $top->update(['status' => 0]);
        $this->assertNull($service->active(BannerCategory::HERO_TOP));
        $bottom->update(['image' => 'public/uploads/banner/missing-'.Str::uuid().'.png']);
        $this->assertNull($service->active(BannerCategory::HERO_BOTTOM));
    }

    public function test_second_active_banner_for_same_placement_is_rejected(): void
    {
        $this->banner(BannerCategory::HERO_TOP, 1, 'First campaign');
        $second = $this->banner(BannerCategory::HERO_TOP, 0, 'Second campaign');

        try {
            app(BannerController::class)->active(Request::create('/admin/banner/active', 'POST', [
                'hidden_id' => $second->id,
            ]));
            $this->fail('A second active banner was allowed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('category_id', $exception->errors());
        }
        $this->assertSame(0, (int) $second->fresh()->status);
    }

    public function test_banner_changes_invalidate_homepage_cache(): void
    {
        $banner = $this->banner(BannerCategory::HERO_TOP, 0, 'Campaign');
        Cache::put(Banner::HOMEPAGE_CACHE_KEY, 'stale', 300);

        $banner->update(['status' => 1]);

        $this->assertNull(Cache::get(Banner::HOMEPAGE_CACHE_KEY));
    }

    public function test_admin_edit_saves_active_and_inactive_status_for_hero_banner(): void
    {
        $banner = $this->banner(BannerCategory::HERO_BOTTOM, 1, 'Campaign');
        $controller = app(BannerController::class);
        $payload = [
            'id' => $banner->id,
            'category_id' => $banner->category_id,
            'link' => '#',
            'image_alt' => 'Campaign',
            'status' => '0',
        ];

        $controller->update(Request::create('/admin/banner/update', 'POST', $payload));
        $this->assertSame(0, (int) $banner->fresh()->status);
        $this->assertNull(app(HeroBannerService::class)->active(BannerCategory::HERO_BOTTOM));

        $payload['status'] = '1';
        $controller->update(Request::create('/admin/banner/update', 'POST', $payload));
        $this->assertSame($banner->id, app(HeroBannerService::class)->active(BannerCategory::HERO_BOTTOM)?->id);
    }

    public function test_admin_can_publish_a_new_hero_strip(): void
    {
        $category = BannerCategory::where('placement_key', BannerCategory::HERO_TOP)->firstOrFail();
        $file = UploadedFile::fake()->image('campaign.png', 1600, 220);

        app(BannerController::class)->store(Request::create('/admin/banner/save', 'POST', [
            'category_id' => $category->id,
            'link' => '#',
            'image_alt' => 'December promotion',
            'status' => '1',
        ], [], ['image' => $file]));

        $banner = Banner::where('category_id', $category->id)->latest('id')->firstOrFail();
        $this->uploadedPaths[] = $banner->image;
        $this->assertSame(1, (int) $banner->status);
        $this->assertSame($banner->id, app(HeroBannerService::class)->active(BannerCategory::HERO_TOP)?->id);
    }

    public function test_banner_destination_rejects_script_urls(): void
    {
        $banner = $this->banner(BannerCategory::HERO_TOP, 0, 'Campaign');

        try {
            app(BannerController::class)->update(Request::create('/admin/banner/update', 'POST', [
                'id' => $banner->id,
                'category_id' => $banner->category_id,
                'link' => 'javascript:alert(1)',
                'image_alt' => 'Campaign',
                'status' => '1',
            ]));
            $this->fail('A script URL was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('link', $exception->errors());
        }
        $this->assertSame(0, (int) $banner->fresh()->status);
    }

    public function test_homepage_data_contains_only_active_hero_banners(): void
    {
        $top = $this->banner(BannerCategory::HERO_TOP, 1, 'Top campaign');
        $bottom = $this->banner(BannerCategory::HERO_BOTTOM, 0, 'Bottom campaign');

        $view = app(FrontendController::class)->index();
        $this->assertSame($top->id, $view->getData()['heroTopBanner']?->id);
        $this->assertNull($view->getData()['heroBottomBanner']);

        $top->update(['status' => 0]);
        $bottom->update(['status' => 1]);
        $view = app(FrontendController::class)->index();
        $this->assertNull($view->getData()['heroTopBanner']);
        $this->assertSame($bottom->id, $view->getData()['heroBottomBanner']?->id);
    }

    public function test_no_hero_promo_keeps_the_existing_hero_and_no_placeholder(): void
    {
        $categoryIds = BannerCategory::whereIn('placement_key', [BannerCategory::HERO_TOP, BannerCategory::HERO_BOTTOM])->pluck('id');
        Banner::whereIn('category_id', $categoryIds)->delete();
        Cache::forget(Banner::HOMEPAGE_CACHE_KEY);

        $view = app(FrontendController::class)->index();
        $this->assertNull($view->getData()['heroTopBanner']);
        $this->assertNull($view->getData()['heroBottomBanner']);

        $home = File::get(resource_path('views/frontEnd/layouts/pages/index.blade.php'));
        $this->assertSame(1, substr_count($home, '<section class="bilai-hero-section">'));
        $this->assertStringContainsString('@if($heroTopBanner)', $home);
        $this->assertStringContainsString('@if($heroBottomBanner)', $home);
    }

    public function test_banner_markup_is_image_only_and_homepage_places_it_around_the_hero(): void
    {
        $banner = $this->banner(BannerCategory::HERO_TOP, 1, '<script>unsafe</script>');
        $html = view('frontEnd.layouts.partials.hero-promo-banner', [
            'banner' => $banner, 'placement' => 'top',
        ])->render();
        $this->assertStringContainsString('&lt;script&gt;unsafe&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('width="1" height="1"', $html);

        $home = File::get(resource_path('views/frontEnd/layouts/pages/index.blade.php'));
        $this->assertLessThan(strpos($home, '<section class="bilai-hero-section">'), strpos($home, "'placement' => 'top'"));
        $this->assertGreaterThan(strpos($home, '</section>', strpos($home, '<section class="bilai-hero-section">')), strpos($home, "'placement' => 'bottom'"));
    }

    private function banner(string $key, int $status, string $alt): Banner
    {
        $category = BannerCategory::where('placement_key', $key)->firstOrFail();
        return Banner::create([
            'category_id' => $category->id,
            'link' => '#',
            'image' => $this->imagePath,
            'image_alt' => $alt,
            'status' => $status,
        ]);
    }
}
