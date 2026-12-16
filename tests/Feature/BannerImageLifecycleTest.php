<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Frontend\FrontendController;
use App\Models\Banner;
use App\Models\BannerCategory;
use App\Support\BannerImage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class BannerImageLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_legacy_image_in_a_separate_document_root_uses_the_current_host(): void
    {
        $documentRoot = storage_path('framework/testing/banner-'.Str::uuid());
        $directory = $documentRoot.'/public/uploads/banner';
        mkdir($directory, 0755, true);
        $name = 'মসলা banner #1.png';
        UploadedFile::fake()->image('source.png', 1060, 395)->move($directory, $name);
        $reference = 'http://old.example/public/uploads/banner/'.rawurlencode($name);
        request()->server->set('DOCUMENT_ROOT', $documentRoot);

        try {
            $image = BannerImage::find($reference);
            $this->assertSame([1060, 395], [$image?->width, $image?->height]);
            $url = $image->url();
            $this->assertStringNotContainsString('old.example', $url);
            $this->withoutMiddleware()->withServerVariables(['DOCUMENT_ROOT' => $documentRoot]);
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
            unlink($directory.'/'.$name);
            $this->get($url)->assertNotFound();
        } finally {
            if (is_file($directory.'/'.$name)) {
                unlink($directory.'/'.$name);
            }
            foreach ([$directory, dirname($directory), $documentRoot.'/public', $documentRoot] as $path) {
                rmdir($path);
            }
        }
    }

    public function test_update_without_image_and_failed_replacement_keep_the_existing_file(): void
    {
        $original = BannerImage::store(UploadedFile::fake()->image('original.png', 1060, 395));
        $banner = Banner::create($this->sliderFields() + ['image' => $original]);
        $controller = app(BannerController::class);
        $payload = $this->sliderFields() + ['id' => $banner->id];
        $staged = null;

        try {
            $controller->update(Request::create('/admin/banner/update', 'POST', $payload));
            $this->assertSame($original, $banner->fresh()->image);

            $corrupt = UploadedFile::fake()->createWithContent('corrupt.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WlS4skAAAAASUVORK5CYII='
            ));
            try {
                $controller->update(Request::create('/admin/banner/update', 'POST', $payload, [], ['image' => $corrupt]));
                $this->fail('An undecodable image was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('image', $exception->errors());
            }

            Banner::updating(function (Banner $record) use ($banner, &$staged) {
                if ($record->is($banner)) {
                    $staged = $record->image;
                    throw new RuntimeException('Database write failed');
                }
            });
            try {
                $controller->update(Request::create('/admin/banner/update', 'POST', $payload, [], [
                    'image' => UploadedFile::fake()->image('মসলা #1.jpg', 1000, 360),
                ]));
                $this->fail('The database error should propagate.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Database write failed', $exception->getMessage());
            }

            $this->assertSame($original, $banner->fresh()->image);
            $this->assertNotNull(BannerImage::find($original));
            $this->assertNotNull($staged);
            $this->assertNull(BannerImage::find($staged));
        } finally {
            BannerImage::discard($original);
            if ($staged) {
                BannerImage::discard($staged);
            }
        }
    }

    public function test_animated_webp_is_validated_and_delivered_without_losing_its_frames(): void
    {
        $data = base64_decode('UklGRtgAAABXRUJQVlA4WAoAAAACAAAAEwAACQAAQU5JTQYAAAAAAAAAAABBTk1GUgAAAAAAAAAAABMAAAkAAEYAAAJWUDggOgAAAPACAJ0BKhQACgA+bSySRaQioZgEAEAGxKALsugACDQAAP7zLD/9izlsCUH/4Vrez2B5qv+klvzAAABBTk1GUgAAAAAAAAAAABMAAAkAAEYAAABWUDggOgAAALQCAJ0BKhQACgA+bSySRYMAgAAA2JQA7AH4AAIXwAD+73bX//wq3DEM1X//2Vj6Vj6Vj94L/dqAAAA=');
        $reference = BannerImage::store(UploadedFile::fake()->createWithContent('animation.webp', $data));

        try {
            $image = BannerImage::find($reference);
            $this->assertSame([20, 10], [$image?->width, $image?->height]);
            $this->assertSame($data, file_get_contents($image->path));
            $this->withoutMiddleware()->get($image->url())->assertOk()->assertHeader('Content-Type', 'image/webp');
        } finally {
            BannerImage::discard($reference);
        }
    }

    public function test_slider_omits_unavailable_or_inactive_images_and_reads_saved_order(): void
    {
        $image = BannerImage::store(UploadedFile::fake()->image('slider.png', 1060, 395));
        $fields = $this->sliderFields();
        Banner::where('category_id', BannerCategory::SLIDER)->update(['status' => 0]);
        $first = Banner::create($fields + ['image' => $image, 'sort_order' => 5]);
        $second = Banner::create($fields + ['image' => $image, 'sort_order' => 8]);
        Banner::create($fields + ['image' => 'public/uploads/banner/missing.png', 'sort_order' => 1]);
        Banner::create(['status' => 0] + $fields + ['image' => $image, 'sort_order' => 2]);
        $controller = app(FrontendController::class);

        try {
            $sliders = $controller->index()->getData()['sliders'];
            $this->assertSame([$first->id, $second->id], $sliders->pluck('banner.id')->all());

            $second->update(['sort_order' => 0]);
            $sliders = $controller->index()->getData()['sliders'];
            $this->assertSame([$second->id, $first->id], $sliders->pluck('banner.id')->all());

            BannerImage::discard($image);
            $this->assertCount(0, $controller->index()->getData()['sliders']);
        } finally {
            BannerImage::discard($image);
        }
    }

    private function sliderFields(): array
    {
        BannerCategory::firstOrCreate(['id' => BannerCategory::SLIDER], ['name' => 'Slider (1060x395)', 'status' => 1]);

        return ['category_id' => BannerCategory::SLIDER, 'status' => 1, 'link' => '/products', 'image_alt' => 'Spice banner'];
    }
}
