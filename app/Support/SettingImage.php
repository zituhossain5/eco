<?php

namespace App\Support;

use App\Models\GeneralSetting;
use Illuminate\Support\Facades\Cache;

class SettingImage
{
    public const DIRECTORY = 'uploads/settings';

    public static function file(string $name): ?string
    {
        if (! preg_match('~^[^/\\\\\x00-\x1f\x7f]+\.(?:jpe?g|png|gif|webp)$~iD', $name)) {
            return null;
        }

        $docroot = request()->server('DOCUMENT_ROOT');
        // The store's own folder first; the shared one still holds pictures saved before stores had their own.
        $roots = [public_path(StoreFiles::folder(self::DIRECTORY)), public_path(self::DIRECTORY), base_path(self::DIRECTORY)];
        if ($docroot) {
            $roots[] = $docroot.'/public/'.self::DIRECTORY;
            $roots[] = $docroot.'/'.self::DIRECTORY;
        }

        foreach ($roots as $root) {
            $directory = realpath($root);
            $path = $directory ? realpath($directory.DIRECTORY_SEPARATOR.$name) : false;
            if (!$path || dirname($path) !== $directory || !is_file($path)
                || !isset(ImageUpload::EXTENSIONS[@getimagesize($path)['mime'] ?? ''])) {
                continue;
            }
            $key = 'setting-image:'.sha1($path.'|'.@filemtime($path).'|'.@filesize($path));
            if (Cache::remember($key, now()->addDay(), fn () => ImageUpload::decodes($path))) {
                return $path;
            }
        }

        return null;
    }

    public static function name(?string $reference): ?string
    {
        $reference = (string) $reference;
        if (preg_match('~^https?://~i', $reference)) {
            $reference = (string) parse_url($reference, PHP_URL_PATH);
        }

        return preg_match('~^/?(?:public/)?uploads/settings/([^/\\\\]+)$~D', StoreFiles::common(rawurldecode($reference)), $parts) ? $parts[1] : null;
    }

    public static function url(?string $reference): ?string
    {
        $name = self::name($reference);
        if ($name === null || ! self::file($name)) {
            return null;
        }

        return route('settings.media', ['key' => rtrim(strtr(base64_encode($name), '+/', '-_'), '=')]);
    }

    public static function footerUrl(?GeneralSetting $settings): ?string
    {
        $color = StorefrontColors::normalize($settings?->footer_color) ?? StorefrontColors::SETTINGS['footer_color'][2];
        $preferred = StorefrontColors::contrastingText($color) === '#ffffff' ? 'white_logo' : 'dark_logo';
        $alternate = $preferred === 'white_logo' ? 'dark_logo' : 'white_logo';

        foreach ([$settings?->footer_logo, $settings?->{$preferred}, $settings?->{$alternate}] as $reference) {
            if ($url = self::url($reference)) {
                return $url;
            }
        }

        $default = 'public/frontEnd/images/footer-figma/bilai-ghor-logo.png';
        $docroot = request()->server('DOCUMENT_ROOT');

        return (is_file(base_path($default)) || ($docroot && is_file($docroot.'/'.$default))) ? asset($default) : null;
    }
}
