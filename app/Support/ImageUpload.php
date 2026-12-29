<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Exception\NotReadableException;
use Intervention\Image\Facades\Image;

class ImageUpload
{
    public const MAX_EDGE = 6000;
    public const MAX_PIXELS = 20_000_000;

    public const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    // [recommended width, recommended height, maximum KiB, additional guidance]
    public const PROFILES = [
        'product' => [1200, 1200, 5120, 'Square images work best.'],
        'bundle' => [1200, 1200, 2048, 'Keep all items in the bundle visible.'],
        'category' => [600, 600, 2048, ''],
        'icon' => [256, 256, 2048, 'Use a square icon.'],
        'brand' => [600, 300, 2048, ''],
        'slider' => [2120, 790, 5120, '1060 × 395 px also works.'],
        'banner-bottom-ads' => [850, 424, 5120, '425 × 212 px also works.'],
        'banner-strip' => [1600, 220, 5120, 'Use a wide banner.'],
        'banner' => [null, null, 5120, 'Match the proportions of the placement.'],
        'popup' => [800, 600, 5120, 'Keep all text inside the image.'],
        'logo' => [600, 240, 1024, 'Transparent PNG or WebP recommended.'],
        'favicon' => [512, 512, 500, 'A square image reads best at browser-tab size.'],
        'social' => [1200, 630, 2048, ''],
        'profile' => [400, 400, 2048, ''],
        'blog' => [1200, 630, 3072, ''],
        'testimonial' => [720, 680, 2048, 'Keep the full review visible.'],
        'campaign' => [null, null, 2048, 'Use the proportions of the campaign placement.'],
    ];

    public static function bannerProfile(?int $category, ?string $placement = null): string
    {
        return match (true) {
            $category === \App\Models\BannerCategory::SLIDER => 'slider',
            $category === 5 => 'banner-bottom-ads',
            in_array($placement, [\App\Models\BannerCategory::HERO_TOP, \App\Models\BannerCategory::HERO_BOTTOM], true) => 'banner-strip',
            default => 'banner',
        };
    }

    public static function rules(string $profile, bool $required = false, bool $gif = false): array
    {
        $limit = self::PROFILES[$profile][2];
        $allowed = $gif ? self::EXTENSIONS : array_diff_key(self::EXTENSIONS, ['image/gif' => true]);

        return ['bail', $required ? 'required' : 'nullable', 'file', function (string $attribute, mixed $value, \Closure $fail) use ($limit, $allowed, $gif) {
            if (! $value instanceof UploadedFile || ! $value->isValid()) {
                $fail('The server did not receive the complete image. Check the file size and try again.');
                return;
            }
            if ($value->getSize() > $limit * 1024) {
                $size = $limit < 1024 ? "$limit KB" : ($limit / 1024).' MB';
                $fail("This image exceeds $size. Compress it and try again.");
                return;
            }
            $path = $value->getRealPath();
            $info = $path ? @getimagesize($path) : false;
            if (! isset($allowed[$info['mime'] ?? ''])) {
                $fail('Select a valid '.($gif ? 'JPG, PNG, WebP or GIF' : 'JPG, PNG or WebP').' image.');
                return;
            }
            if (min($info[0], $info[1]) < 16 || max($info[0], $info[1]) > self::MAX_EDGE || $info[0] * $info[1] > self::MAX_PIXELS) {
                $fail('Use an image with sides between 16 and 6000 pixels and at most 20 megapixels.');
                return;
            }
            if (! self::decodes($path)) {
                $fail('The selected file could not be decoded as an image. Try another file.');
            }
        }];
    }

    public static function decodes(string $path): bool
    {
        try {
            Image::make($path)->destroy();
            return true;
        } catch (NotReadableException) {
            return WebpAnimation::decodes($path);
        } catch (\Throwable $exception) {
            report($exception);
            return false;
        }
    }

    /** Store a previously validated file and return its path relative to public/ (in the current store's own folder). */
    public static function store(UploadedFile $file, string $directory, string $field, ?int $webpEdge = null): string
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;
        $original = self::EXTENSIONS[$info['mime'] ?? ''] ?? null;
        $extension = $original && $webpEdge ? 'webp' : $original;
        if (! $extension) {
            throw ValidationException::withMessages([$field => 'The selected file is not a supported image.']);
        }

        $directory = StoreFiles::folder($directory);
        $name = Str::uuid().'.'.$extension;
        $target = public_path($directory.'/'.$name);
        try {
            File::ensureDirectoryExists(dirname($target));
            if ($webpEdge) {
                $image = Image::make($path);
                if ($image->mime() === 'image/jpeg' && function_exists('exif_read_data')) {
                    $image->orientate();
                }
                $image->resize($webpEdge, $webpEdge, function ($constraint) {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                })->save($target, 90, 'webp');
                $image->destroy();
            } else {
                $file->move(dirname($target), $name);
            }
        } catch (\Throwable $exception) {
            File::delete($target);
            report($exception);
            throw ValidationException::withMessages([$field => 'The image could not be stored. Try again or contact the site administrator.']);
        }

        return $directory.'/'.$name;
    }
}
