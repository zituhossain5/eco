<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;
use Tests\TestCase;

class BannerImageDeliveryTest extends TestCase
{
    public function test_banner_urls_serve_the_original_and_webp_from_the_application_directory(): void
    {
        $this->withoutMiddleware();

        $directory = base_path('public/uploads/banner');
        File::ensureDirectoryExists($directory);
        $name = 'delivery-'.Str::uuid().'.png';
        $original = $directory.DIRECTORY_SEPARATOR.$name;
        $variant = $original.'.webp';

        try {
            UploadedFile::fake()->image($name, 100, 40)->move($directory, $name);
            Image::make($original)->save($variant, 80, 'webp');

            foreach (['/public/uploads/banner/', '/uploads/banner/'] as $prefix) {
                $png = $this->get($prefix.$name)->assertOk()->assertHeader('Content-Type', 'image/png');
                $webp = $this->get($prefix.$name.'.webp')->assertOk()->assertHeader('Content-Type', 'image/webp');

                $this->assertSame(realpath($original), $png->baseResponse->getFile()->getRealPath());
                $this->assertSame(realpath($variant), $webp->baseResponse->getFile()->getRealPath());
            }

            File::put($original, 'Invalid image');
            $this->getJson('/public/uploads/banner/'.$name)->assertNotFound();
            $this->getJson('/public/uploads/banner/missing-'.$name)->assertNotFound();
        } finally {
            File::delete([$original, $variant]);
        }
    }
}
