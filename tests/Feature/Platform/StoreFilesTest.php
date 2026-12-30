<?php

namespace Tests\Feature\Platform;

use App\Models\Banner;
use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\GeneralSetting;
use App\Models\Popup;
use App\Models\User;
use App\Support\BannerImage;
use App\Support\SettingImage;
use App\Support\StoreFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Prompt §2: uploaded files are separate per store, and no store can delete another store's file. */
class StoreFilesTest extends TestCase
{
    use UsesTwoStores;

    /** @var string[] paths under public/ made by a test */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
    }

    protected function tearDown(): void
    {
        File::delete(array_map('public_path', $this->made));
        File::deleteDirectory(public_path('uploads/stores/store-a'));
        File::deleteDirectory(public_path('uploads/stores/store-b'));
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_every_store_has_its_own_folder_and_eco_earth_keeps_the_old_one(): void
    {
        $this->onStore('b', function () {
            $this->assertSame('uploads/stores/store-b/product/meta', StoreFiles::folder('uploads/product/meta'));
            $this->assertSame('uploads/stores/store-b/review_images', StoreFiles::folder('review_images'));
            $this->assertSame('public/uploads/product/x.jpg', StoreFiles::common('public/uploads/stores/store-b/product/x.jpg'));
            $this->assertSame('uploads/product/x.jpg', StoreFiles::common('uploads/product/x.jpg'));
            $this->assertSame('', StoreFiles::common('uploads/stores/store-a/product/x.jpg'));
        });

        $this->storeA->update(['storage_key' => null]); // moved in from before the platform, like Eco Earth BD
        $this->onStore('a', fn () => $this->assertSame('uploads/product', StoreFiles::folder('uploads/product')));

        app(\App\Platform\MerchantContext::class)->forget();
        config(['platform.enabled' => false]);
        $this->assertSame('uploads/product', StoreFiles::folder('uploads/product'));
    }

    public function test_a_store_deletes_only_its_own_files(): void
    {
        $mine = $this->file('uploads/stores/store-b/product/mine.jpg');
        $theirs = $this->file('uploads/stores/store-a/product/theirs.jpg');
        $eco = $this->file('uploads/product/phase6-eco.jpg');
        $shared = $this->file('uploads/default/phase6-shared.png');

        $this->onStore('b', function () use ($mine, $theirs, $eco, $shared) {
            StoreFiles::delete(
                'public/'.$theirs, $eco, 'public/'.$eco, $shared, null, '', '.env', '../.env', public_path($eco),
                'uploads/stores/store-b/../store-a/product/theirs.jpg', 'uploads/stores/store-b/../../product/phase6-eco.jpg', 'https://a.saas.test/public/'.$theirs,
            );
            foreach ([$theirs, $eco, $shared, '../.env'] as $kept) {
                $this->assertFileExists(public_path($kept));
            }

            StoreFiles::delete('public/'.$mine);
            $this->assertFileDoesNotExist(public_path($mine));
        });

        $this->storeA->update(['storage_key' => null]);
        $this->onStore('a', function () use ($theirs, $eco, $shared) {
            StoreFiles::delete($theirs, $shared, 'public/'.$eco);
            $this->assertFileExists(public_path($theirs));
            $this->assertFileExists(public_path($shared));
            $this->assertFileDoesNotExist(public_path($eco));
        });
    }

    public function test_everything_uploaded_in_a_store_lands_in_its_folder(): void
    {
        $owner = $this->onStore('b', function () {
            Banner::query()->delete();

            return $this->makeAdmin('files@b.test');
        });
        $before = $this->sharedFiles();
        $this->actingAsAt('b', $owner);
        $host = 'http://b.saas.test';

        $this->post("$host/admin/blog/store", ['title' => 'Files post', 'description' => 'x', 'short_description' => 'x', 'image' => $this->picture(), 'image_alt' => 'x', 'status' => 1]);
        $this->post($host.route('brands.store', [], false), ['name' => 'Files brand', 'image' => $this->picture(), 'image_alt' => 'x', 'status' => 1]);
        $this->post($host.route('categories.store', [], false), ['name' => 'Files category', 'image' => $this->picture(), 'icon' => $this->picture(), 'image_alt' => 'x', 'icon_alt' => 'x', 'status' => 1]);
        $this->post($host.route('admin.popup.store', [], false), ['image' => $this->picture(), 'image_alt' => 'x', 'status' => 1]);

        $this->onStore('b', function () use ($owner) {
            $paths = [
                'blog' => Blog::where('title', 'Files post')->value('image'),
                'brand' => Brand::where('name', 'Files brand')->value('image'),
                'category' => Category::where('name', 'Files category')->value('image'),
                'popup' => Popup::latest('id')->value('image'),
                'banner' => BannerImage::store($this->picture()),
                'staff photo' => \App\Support\UserProfileImage::store($this->picture()),
            ];
            foreach ($paths as $what => $path) {
                $this->assertMatchesRegularExpression('~^(public/)?uploads/stores/store-b/[a-z]+/[^/]+$~', (string) $path, $what);
                $this->assertFileExists(public_path(preg_replace('~^public/~', '', $path)), $what);
            }
            $this->assertNotNull(BannerImage::find($paths['banner']), 'the banner is shown from the store folder');

            BannerImage::discard($paths['banner']);
            \App\Support\UserProfileImage::discard($paths['staff photo']);
            $this->assertFileDoesNotExist(public_path(substr($paths['banner'], 7)));
            $this->assertFileDoesNotExist(public_path(substr($paths['staff photo'], 7)));
        });
        $this->assertSame($before, $this->sharedFiles(), 'nothing was added to the folders of Eco Earth BD');
    }

    public function test_a_customers_photo_goes_to_the_store_folder_and_replaces_only_a_file_of_the_store(): void
    {
        $theirs = $this->file('uploads/stores/store-a/customer/theirs.webp');
        $old = $this->file('uploads/stores/store-b/customer/old.webp');
        [$customer, $place] = $this->onStore('b', function () use ($theirs) {
            $division = \App\Models\DeliveryDivision::query()->firstOrCreate(['name' => 'Files Division']);
            $district = \App\Models\DeliveryDistrict::forceCreate(['division_id' => $division->id, 'name' => 'Files District', 'status' => 1]);
            $thana = \App\Models\DeliveryThana::forceCreate(['district_id' => $district->id, 'name' => 'Files Thana', 'status' => 1]);
            $customer = Customer::forceCreate(['name' => 'Buyer', 'slug' => 'buyer', 'phone' => '01799111222', 'password' => bcrypt('x'), 'status' => 'active', 'image' => 'public/'.$theirs]);

            return [$customer, ['district_id' => $district->id, 'thana_id' => $thana->id]];
        });
        $save = function () use ($customer, $place) {
            $this->onStore('b', fn () => null);
            $this->actingAs($customer->fresh(), 'customer')->post('http://b.saas.test'.route('customer.profile_update', [], false), $place + [
                'name' => 'Buyer', 'phone' => '01799111222', 'address' => 'Road 1', 'image' => $this->picture(),
            ])->assertSessionHasNoErrors();

            return $this->onStore('b', fn () => $customer->fresh()->image);
        };

        $first = $save();
        $this->assertStringStartsWith('public/uploads/stores/store-b/customer/', $first);
        $this->assertFileExists(public_path($theirs));

        $this->onStore('b', fn () => $customer->forceFill(['image' => 'public/'.$old])->save());
        $save();
        $this->assertFileDoesNotExist(public_path($old));
    }

    public function test_google_and_facebook_login_are_only_for_the_store_that_owns_the_keys(): void
    {
        $this->get('http://b.saas.test/customer/login')->assertOk()->assertDontSee('Continue with Google');
        $this->get('http://b.saas.test/customer/auth/google/redirect')->assertNotFound();
        $this->get('http://b.saas.test/customer/auth/google/callback?error=1')->assertNotFound();

        $this->storeB->update(['storage_key' => null]);
        app(\App\Platform\MerchantContext::class)->forget();
        $this->get('http://b.saas.test/customer/login')->assertOk()->assertSee('Continue with Google');
    }

    public function test_a_store_logo_is_saved_and_shown_from_its_folder(): void
    {
        $this->file('uploads/stores/store-b/settings/logo.png', $this->png());
        $this->file('uploads/stores/store-a/settings/other.png', $this->png());

        $this->onStore('b', function () {
            $this->assertSame('logo.png', SettingImage::name('public/uploads/stores/store-b/settings/logo.png'));
            $this->assertNotNull(SettingImage::url('public/uploads/stores/store-b/settings/logo.png'));
            $this->assertNull(SettingImage::url('public/uploads/stores/store-a/settings/other.png'));
        });
    }

    public function test_a_path_typed_as_text_cannot_delete_another_stores_picture(): void
    {
        $theirs = $this->file('uploads/stores/store-a/blogs/theirs.jpg');
        $owner = $this->onStore('b', function () use ($theirs) {
            $this->blog = Blog::forceCreate(['title' => 'Trick', 'slug' => 'trick-'.Str::random(5), 'description' => 'x', 'short_description' => 'x', 'image' => $theirs, 'status' => 1]);

            return $this->makeAdmin('trick@b.test');
        });
        $this->actingAsAt('b', $owner);
        $url = 'http://b.saas.test'.route('admin.blog.delete', $this->blog->id, false);
        in_array('DELETE', \Illuminate\Support\Facades\Route::getRoutes()->getByName('admin.blog.delete')->methods(), true) ? $this->delete($url) : $this->get($url);

        $this->assertNull($this->onStore('b', fn () => Blog::find($this->blog->id)));
        $this->assertFileExists(public_path($theirs));
    }

    /** New code must not go round StoreFiles. */
    public function test_no_code_saves_to_or_deletes_from_the_shared_folders_directly(): void
    {
        $wrong = [];
        foreach (File::allFiles(app_path()) as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());
            foreach (preg_split('/\R/', $file->getContents()) as $number => $line) {
                if (preg_match('~^\s*(\*|//|/\*)~', $line)) {
                    continue;
                }
                // A folder under public/uploads that is not passed through StoreFiles::folder()
                if (preg_match('~[\'"](public/)?uploads/(?!default/|stores)[a-z_-]+~', $line) && ! preg_match('~StoreFiles::|ImageUpload::store\(~', $line) && ! in_array($name, self::READS_ONLY, true)) {
                    $wrong[] = $name.':'.($number + 1).' folder';
                }
                // Deleting a public file by a path from the database
                if (preg_match('~(unlink|File::delete)\(~', $line) && ! in_array($name, self::DELETES_OWN_TEMPORARY_FILES, true)) {
                    $wrong[] = $name.':'.($number + 1).' delete';
                }
            }
        }

        $this->assertSame([], $wrong);
    }

    /** Files that only recognise or show a path. */
    private const READS_ONLY = [
        'Http/Middleware/LockStore.php', 'Http/Controllers/Frontend/PublicUploadImageController.php', 'Support/StoreFiles.php',
        'Support/ProductVideo.php', 'Support/CategoryImage.php', 'Support/BannerImage.php', 'Support/SettingImage.php', 'Support/UserProfileImage.php',
        'Http/Controllers/Admin/KittenPackController.php', 'Http/Controllers/Admin/ManualPaymentGatewayController.php', 'Http/Controllers/Admin/TestimonialController.php',
        'Services/ProductImport/ProductImporter.php', 'Services/ProductImport/ImportImages.php', 'Models/User.php',
    ];

    /** Files that remove only what they wrote themselves a moment ago, or private files. */
    private const DELETES_OWN_TEMPORARY_FILES = [
        'Support/StoreFiles.php', 'Support/ImageUpload.php', 'Support/WebpVariant.php', 'Support/CategoryImage.php', 'Support/UserProfileImage.php',
        'Http/Controllers/Admin/GeneralSettingController.php', 'Http/Controllers/Admin/BackupController.php', 'Http/Controllers/Admin/ProductImportController.php',
        'Services/BackupEncryptionService.php', 'Services/DatabaseBackupService.php', 'Services/DriveBackupRunner.php', 'Services/SitemapService.php',
        'Console/Commands/Platform/StoreSnapshot.php',
    ];

    private Blog $blog;

    private function file(string $path, string $contents = 'x'): string
    {
        File::ensureDirectoryExists(dirname(public_path($path)));
        File::put(public_path($path), $contents);

        return $this->made[] = $path;
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 20));

        return ob_get_clean();
    }

    private function picture(): UploadedFile
    {
        $file = tempnam(sys_get_temp_dir(), 'pic');
        imagejpeg(imagecreatetruecolor(1200, 1200), $file);

        return new UploadedFile($file, 'picture.jpg', 'image/jpeg', null, true);
    }

    /** @return string[] every file in public/uploads outside the store folders */
    private function sharedFiles(): array
    {
        return collect(File::allFiles(public_path('uploads')))->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->reject(fn (string $path) => str_starts_with($path, 'stores/'))->sort()->values()->all();
    }
}
