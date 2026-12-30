<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\GeneralSettingController;
use App\Models\Category;
use App\Models\GeneralSetting;
use App\Models\Product;
use App\Models\User;
use App\Support\ImageUpload;
use App\Support\SettingImage;
use App\Support\StorefrontColors;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StorefrontAppearanceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_button_colors_persist_and_contrast_is_enforced(): void
    {
        $settings = $this->settings();
        $controller = app(GeneralSettingController::class);
        $input = ['id' => $settings->id, 'name' => $settings->name];
        $this->assertSame(['#ffff99', '#000000'], StorefrontColors::buttonColors($settings, 'primary'));

        $colors = ['primary_button_bg' => '#152244', 'primary_button_text' => '#fff', 'secondary_button_bg' => '#d2eab4', 'secondary_button_text' => '#171717'];
        $controller->update(Request::create('/admin/settings/update', 'POST', $input + $colors));
        $settings->refresh();
        $this->assertSame('#ffffff', $settings->primary_button_text);
        $this->assertSame('#d2eab4', $settings->secondary_button_bg);
        $this->assertSame('#171717', $settings->secondary_button_text);

        $tokens = StorefrontColors::tokens($settings);
        foreach (['primary', 'secondary'] as $kind) {
            foreach (['bg', 'hover', 'pressed'] as $state) {
                $this->assertGreaterThanOrEqual(4.5, StorefrontColors::contrast($tokens["button-$kind-$state"], $tokens["button-$kind-text"]));
            }
        }

        foreach (['red', '#191919'] as $invalid) {
            try {
                $controller->update(Request::create('/admin/settings/update', 'POST', $input + ['primary_button_text' => $invalid]));
                $this->fail('An invalid or low-contrast color was stored.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('primary_button_text', $exception->errors());
                $this->assertSame('#ffffff', $settings->fresh()->primary_button_text);
            }
        }
    }

    public function test_footer_logo_replacement_preserves_independent_branding_and_shared_files(): void
    {
        $settings = $this->settings();
        $header = 'public/'.ImageUpload::store(UploadedFile::fake()->image('header.png', 600, 240), SettingImage::DIRECTORY, 'white_logo');
        $settings->update(['white_logo' => $header, 'footer_color' => '#084b15']);
        $controller = app(GeneralSettingController::class);
        $input = ['id' => $settings->id, 'name' => $settings->name];
        $paths = [$header];

        try {
            $this->assertSame(SettingImage::url($header), SettingImage::footerUrl($settings));
            $this->assertNotNull(SettingImage::footerUrl($settings));

            $settings->update(['footer_logo' => $header]);
            for ($i = 0; $i < 2; $i++) {
                $controller->update(Request::create('/admin/settings/update', 'POST', $input, [], [
                    'footer_logo' => UploadedFile::fake()->image('footer.png', 600, 240),
                ]));
                $paths[] = $settings->refresh()->footer_logo;
            }

            $this->assertSame($header, $settings->white_logo);
            $this->assertFileExists(base_path($header));
            $this->assertFileDoesNotExist(base_path($paths[1]));
            $this->assertFileExists(base_path($paths[2]));
            $this->assertNotSame(SettingImage::url($header), SettingImage::footerUrl($settings));
            $this->withoutMiddleware()->get(SettingImage::footerUrl($settings))->assertOk()->assertHeader('Content-Type', 'image/webp');
        } finally {
            foreach ($paths as $reference) {
                File::delete(base_path($reference));
            }
        }
    }

    public function test_upload_profiles_accept_non_exact_dimensions_and_reject_bad_content(): void
    {
        $rules = ['image' => ImageUpload::rules('slider', true, gif: true)];
        $this->assertTrue(Validator::make(['image' => UploadedFile::fake()->image('wide.jpg', 2048, 718)], $rules)->passes());
        $this->assertTrue(Validator::make(['image' => UploadedFile::fake()->image('banner.png', 1060, 395)], $rules)->passes());

        $files = [
            UploadedFile::fake()->createWithContent('payload.png', '<html>not an image</html>'),
            UploadedFile::fake()->image('large.png')->size(5121),
            UploadedFile::fake()->image('tiny.png', 10, 12),
        ];
        foreach ($files as $file) {
            $this->assertTrue(Validator::make(['image' => $file], $rules)->fails());
        }
    }

    public function test_product_gallery_stores_the_actual_format_and_preserves_comparison_price_data(): void
    {
        $admin = User::factory()->create(['status' => 1]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));
        $admin->givePermissionTo(Permission::findOrCreate('products.create', 'admin'));
        $category = Category::create(['name' => 'Spice Images', 'slug' => 'spice-images-fixture', 'status' => 1]);
        $path = null;

        try {
            $response = $this->actingAs($admin, 'admin')->post(route('products.store'), [
                'name' => 'Spice Gallery Fixture', 'category_id' => $category->id,
                'new_price' => 450, 'old_price' => 380, 'product_type' => 'physical',
                'status' => 1, 'description' => '<p>Whole spices.</p>',
                'image' => [UploadedFile::fake()->image('Spices #1.png', 320, 240)],
                'image_alt' => ['Whole spices in a bowl'],
            ]);
            $product = Product::where('name', 'Spice Gallery Fixture')->first();
            $path = $product?->images()->first()?->image;

            $response->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
            $this->assertMatchesRegularExpression('~^uploads/product/[a-f0-9-]+\.png$~D', $path);
            $this->assertSame('image/png', getimagesize(public_path($path))['mime']);
            $this->assertEquals(380, $product->old_price);
            $card = view('frontEnd.layouts.partials.product-card', ['value' => $product, 'key' => 0])->render();
            $this->assertStringNotContainsString('bilai-price-old', $card);
            $this->assertStringNotContainsString('bilai-discount-badge', $card);
        } finally {
            if ($path) {
                File::delete([public_path($path), public_path($path.'.webp')]);
            }
        }
    }

    public function test_product_card_uses_a_sharp_image_source(): void
    {
        $original = 'storage/framework/testing/card-photo-'.uniqid().'.png';
        $thumbnail = 'storage/framework/testing/card-thumbnail-'.uniqid().'.png';
        $files = [
            $original => UploadedFile::fake()->image('original.png', 1400, 900),
            $original.'.webp' => UploadedFile::fake()->image('wide.webp', 800, 514),
            $thumbnail => UploadedFile::fake()->image('original.png', 1400, 900),
            $thumbnail.'.webp' => UploadedFile::fake()->image('small.webp', 170, 109),
        ];

        try {
            foreach ($files as $path => $image) {
                File::copy($image->getPathname(), base_path($path));
            }

            $component = '<x-picture product card :src="$image" />';
            $sharp = Blade::render($component, ['image' => $original]);
            $this->assertStringContainsString('srcset="'.asset($original.'.webp').'"', $sharp);
            $this->assertStringContainsString('media="(max-resolution: 1dppx)"', $sharp);
            $this->assertStringContainsString('src="'.asset($original).'"', $sharp);

            $undersized = Blade::render($component, ['image' => $thumbnail]);
            $this->assertStringNotContainsString('srcset=', $undersized);
            $this->assertStringContainsString('src="'.asset($thumbnail).'"', $undersized);
        } finally {
            File::delete(array_map(base_path(...), array_keys($files)));
        }
    }

    private function settings(): GeneralSetting
    {
        return GeneralSetting::create([
            'name' => 'Appearance Testing', 'status' => 1, 'white_logo' => '', 'dark_logo' => '',
            'favicon' => '', 'primary_color' => '#ffff99', 'secodery_color' => '#8b4513',
        ]);
    }
}
