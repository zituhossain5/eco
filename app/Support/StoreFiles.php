<?php

namespace App\Support;

use App\Platform\MerchantContext;
use Illuminate\Support\Facades\File;

/**
 * Public files (pictures, videos) per store. The store that was there before the platform
 * (no storage_key) keeps public/uploads/...; every other store has public/uploads/stores/<its key>/...
 * Save into folder(), check a saved path with common(), and delete only through delete().
 */
class StoreFiles
{
    private const ROOT = 'uploads/stores/';

    /** Where the current store saves: "uploads/product" → "uploads/stores/<key>/product". Keeps a leading "public/". */
    public static function folder(string $folder): string
    {
        $key = self::key();
        if ($key === null) {
            return $folder;
        }

        return preg_replace('~^(public/)?(?:uploads/)?~', '$1'.self::ROOT.$key.'/', $folder, 1);
    }

    /** A saved path of the current store without its own folder in it; '' for a path in another store's folder. */
    public static function common(?string $path): string
    {
        $path = (string) $path;
        if (! preg_match('~^(/?(?:public/)?)uploads/stores/([^/]*)/?(.*)$~Ds', $path, $parts)) {
            return $path;
        }

        return $parts[2] !== '' && $parts[2] === self::key() ? $parts[1].'uploads/'.$parts[3] : '';
    }

    /** Deletes saved files ("public/uploads/x.jpg" or "uploads/x.jpg"), but only those of the current store. */
    public static function delete(?string ...$paths): void
    {
        foreach ($paths as $path) {
            $path = preg_replace('~^/?(?:public/)?~', '', (string) $path);
            if (self::owns($path)) {
                File::delete(public_path($path));
            }
        }
    }

    private static function owns(string $path): bool
    {
        if (preg_match('~(^|/)\.{1,2}(/|$)|[\\\\\x00]~', $path) || str_starts_with($path, 'uploads/default/')) {
            return false;
        }
        $key = self::key();

        return $key === null
            ? preg_match('~^(uploads|review_images|complaints)/.~', $path) && ! str_starts_with($path, self::ROOT)
            : str_starts_with($path, self::ROOT.$key.'/');
    }

    private static function key(): ?string
    {
        return app(MerchantContext::class)->current()?->storage_key ?: null;
    }
}
