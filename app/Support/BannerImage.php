<?php

namespace App\Support;

use App\Models\Banner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BannerImage
{
    public const DIRECTORY = 'uploads/banner';

    private function __construct(
        public readonly string $path,
        public readonly string $mime,
        public readonly int $width,
        public readonly int $height,
    ) {}

    public function url(): string
    {
        // Keep a file extension out of the public route so a static file handler cannot intercept it.
        $key = rtrim(strtr(base64_encode(basename($this->path)), '+/', '-_'), '=');

        return route('banner.media', ['key' => $key]);
    }

    public static function find(?string $reference): ?self
    {
        $name = self::filename($reference);
        if ($name === null) {
            return null;
        }

        return self::file($name) ?? (WebpVariant::supports($name) ? self::file($name.'.webp') : null);
    }

    public static function file(string $name): ?self
    {
        if (! preg_match('~^[^/\\\\\x00-\x1f\x7f]+\.(?:jpe?g|png|webp|gif)$~iD', $name)) {
            return null;
        }

        // The store's own folder first; the shared one still holds pictures saved before stores had their own.
        $directories = [public_path(StoreFiles::folder(self::DIRECTORY)), public_path(self::DIRECTORY), base_path(self::DIRECTORY)];
        $documentRoot = request()->server('DOCUMENT_ROOT');
        if (is_string($documentRoot) && $documentRoot !== '') {
            $directories[] = $documentRoot.'/public/'.self::DIRECTORY;
            $directories[] = $documentRoot.'/'.self::DIRECTORY;
        }

        foreach (array_unique($directories) as $directory) {
            $root = realpath($directory);
            $path = $root === false ? false : realpath($root.DIRECTORY_SEPARATOR.$name);
            if ($path === false || dirname($path) !== $root || ! is_file($path) || ! is_readable($path)) {
                continue;
            }

            $dimensions = @getimagesize($path);
            if (! isset(ImageUpload::EXTENSIONS[$dimensions['mime'] ?? '']) || $dimensions[0] < 1 || $dimensions[1] < 1) {
                continue;
            }

            $modified = @filemtime($path);
            $size = @filesize($path);
            if ($modified === false || $size === false) {
                continue;
            }

            $cacheKey = 'banner-image-v1:'.sha1($path.'|'.$modified.'|'.$size);
            if (Cache::remember($cacheKey, now()->addDay(), fn () => ImageUpload::decodes($path))) {
                return new self($path, $dimensions['mime'], $dimensions[0], $dimensions[1]);
            }
        }

        return null;
    }

    public static function store(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;
        $extension = ImageUpload::EXTENSIONS[$info['mime'] ?? ''] ?? null;

        if ($extension && $info[0] * $info[1] > 20_000_000) {
            throw ValidationException::withMessages(['image' => 'The banner must be no larger than 20 megapixels.']);
        }

        if (! $extension || ! ImageUpload::decodes($path)) {
            throw ValidationException::withMessages(['image' => 'The banner could not be read. Upload a valid JPG, PNG, WebP, or GIF image.']);
        }

        $name = Str::uuid().'.'.$extension;
        $directory = StoreFiles::folder(self::DIRECTORY);
        $reference = 'public/'.$directory.'/'.$name;

        try {
            File::ensureDirectoryExists(public_path($directory));
            $file->move(public_path($directory), $name);
        } catch (\Throwable $exception) {
            self::discard($reference);
            report($exception);

            throw ValidationException::withMessages(['image' => 'The server could not store the banner. Try again or ask your hosting administrator to check the banner upload directory.']);
        }

        return $reference;
    }

    public static function removeUnused(?string $reference): void
    {
        $name = self::filename($reference);
        if (! $name || ! Str::isUuid(pathinfo($name, PATHINFO_FILENAME))) {
            return;
        }

        if (! Banner::whereNotNull('image')->pluck('image')->contains(fn ($image) => in_array(self::filename($image), [$name, $name.'.webp'], true))) {
            self::discard($reference);
        }
    }

    public static function discard(string $reference): void
    {
        $name = self::filename($reference);
        if ($name && Str::isUuid(pathinfo($name, PATHINFO_FILENAME))) {
            $path = StoreFiles::folder(self::DIRECTORY).'/'.$name;
            StoreFiles::delete($path, $path.'.webp');
        }
    }

    private static function filename(?string $reference): ?string
    {
        $reference = trim((string) $reference);
        if (preg_match('~^(?:https?:)?//~i', $reference)) {
            $reference = (string) parse_url($reference, PHP_URL_PATH);
        }

        return preg_match('~^/?(?:public/)?uploads/banner/([^/\\\\\x00-\x1f\x7f]+)$~D', StoreFiles::common(rawurldecode($reference)), $parts)
            ? $parts[1]
            : null;
    }

}
