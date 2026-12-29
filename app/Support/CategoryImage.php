<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Facades\Image;
use Throwable;

class CategoryImage
{
    public const PLACEHOLDER = 'public/uploads/default/no-image.png';

    public static function source(?string $path): ?string
    {
        if ($path && preg_match('~^https?://~i', $path)) {
            return $path;
        }

        $local = self::localPath($path);

        return $local ? 'public/'.implode('/', array_map('rawurlencode', explode('/', $local))) : null;
    }

    public static function saveFor(Category|Subcategory $record, array $attributes, Request $request): void
    {
        $folder = $record instanceof Category ? 'category' : 'subcategory';
        $fields = $record instanceof Category ? ['image', 'icon'] : ['image'];
        $newPaths = [];
        $oldPaths = [];

        try {
            foreach ($fields as $field) {
                unset($attributes[$field]);
                if ($file = $request->file($field)) {
                    $oldPaths[] = $record->getAttribute($field);
                    $newPaths[] = $attributes[$field] = self::store($file, $folder, $field);
                }
            }

            $record->getConnection()->transaction(fn () => $record->fill($attributes)->save());
        } catch (Throwable $exception) {
            self::remove($folder, ...$newPaths);
            throw $exception;
        }

        self::remove($folder, ...$oldPaths);
    }

    public static function remove(string $folder, ?string ...$paths): void
    {
        foreach ($paths as $path) {
            $local = self::localPath($path);
            if ($local && str_starts_with(StoreFiles::common($local), 'uploads/'.$folder.'/')) {
                StoreFiles::delete($local);
            }
        }
    }

    private static function store(UploadedFile $file, string $folder, string $field): string
    {
        $directory = StoreFiles::folder('uploads/'.$folder);
        $relativePath = $directory.'/'.$field.'-'.Str::uuid().'.webp';
        $target = public_path($relativePath);

        try {
            File::ensureDirectoryExists(public_path($directory), 0755);
            $image = Image::make($file->getRealPath());
            if ($image->mime() === 'image/jpeg' && function_exists('exif_read_data')) {
                $image->orientate();
            }
            if ($field === 'icon') {
                $image->fit(64, 64, fn ($constraint) => $constraint->upsize());
            }
            $image->save($target, 90, 'webp');
        } catch (Throwable $exception) {
            File::delete($target);
            report($exception);

            throw ValidationException::withMessages([
                $field => 'The image could not be saved. Please try another JPG, PNG or WebP image.',
            ]);
        }

        return 'public/'.$relativePath;
    }

    private static function localPath(?string $path): ?string
    {
        $path = ltrim(trim((string) $path), '/');
        foreach (array_unique([$path, rawurldecode($path)]) as $candidate) {
            $relative = str_starts_with($candidate, 'public/') ? substr($candidate, 7) : $candidate;
            if (str_starts_with($relative, 'uploads/') && ! str_contains($relative, '\\') && ! str_contains($relative, "\0")
                && ! preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $relative) && is_file(public_path($relative))) {
                return $relative;
            }
        }

        return null;
    }
}
