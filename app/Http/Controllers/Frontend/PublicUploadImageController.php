<?php

namespace App\Http\Controllers\Frontend;

use App\Support\BannerImage;
use App\Support\SettingImage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicUploadImageController
{
    public const FOLDERS = ['banner', 'users', 'settings'];

    public function banner(string $key): BinaryFileResponse
    {
        $filename = base64_decode(strtr($key, '-_', '+/'), true);
        abort_if($filename === false, 404);

        return $this->bannerFile($filename);
    }

    public function setting(string $key): BinaryFileResponse
    {
        $filename = base64_decode(strtr($key, '-_', '+/'), true);
        $path = $filename === false ? null : SettingImage::file($filename);
        abort_if($path === null, 404);
        $mime = @getimagesize($path)['mime'] ?? null;
        abort_if($mime === null, 404);

        return $this->imageResponse($path, $mime);
    }

    public function __invoke(string $filename, string $folder): BinaryFileResponse
    {
        // Some deployments keep Laravel's public directory outside the static web root.
        abort_unless(in_array($folder, self::FOLDERS, true), 404);
        if ($folder === 'banner') {
            return $this->bannerFile($filename);
        }

        $directory = realpath(public_path('uploads/'.$folder));
        abort_if($directory === false, 404);

        $path = realpath($directory.DIRECTORY_SEPARATOR.$filename);
        abort_unless($path !== false && dirname($path) === $directory && is_file($path), 404);

        $type = @getimagesize($path)['mime'] ?? null;
        abort_unless(in_array($type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true), 404);

        return $this->imageResponse($path, $type);
    }

    private function bannerFile(string $filename): BinaryFileResponse
    {
        $image = BannerImage::file($filename);
        abort_if($image === null, 404);

        return $this->imageResponse($image->path, $image->mime);
    }

    private function imageResponse(string $path, string $mime): BinaryFileResponse
    {
        return response()->file($path, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
