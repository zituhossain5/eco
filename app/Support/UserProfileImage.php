<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Facades\Image;
use Throwable;

class UserProfileImage
{
    private const DIRECTORY = 'uploads/users';

    public static function store(UploadedFile $file): string
    {
        $filename = 'profile-'.Str::uuid().'.webp';
        $folder = StoreFiles::folder(self::DIRECTORY);
        $path = public_path($folder.'/'.$filename);

        try {
            File::ensureDirectoryExists(dirname($path));
            $image = Image::make($file->getRealPath());
            if ($image->mime() === 'image/jpeg' && function_exists('exif_read_data')) {
                $image->orientate();
            }
            $image->resize(200, 200, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize();
            })->save($path, 90, 'webp');
        } catch (Throwable $exception) {
            File::delete($path);
            report($exception);

            throw ValidationException::withMessages(['image' => 'The profile image could not be saved. Try a valid JPG, PNG or WebP image up to 5 MB.']);
        }

        return 'public/'.$folder.'/'.$filename;
    }

    public static function removeUnused(?string $stored): void
    {
        $relative = ltrim(rawurldecode((string) $stored), '/');
        if (! preg_match('~^(?:public/)?uploads/users/((?:profile-[0-9a-f-]+|[0-9]{10,}-[^/\\\\]+)\.webp)$~iD', StoreFiles::common($relative), $matches)) {
            return;
        }

        $relative = StoreFiles::folder(self::DIRECTORY).'/'.$matches[1];
        $references = [$stored, $relative, '/'.$relative, 'public/'.$relative, '/public/'.$relative];
        $encoded = str_replace('%2F', '/', rawurlencode($relative));
        $references = [...$references, $encoded, '/'.$encoded, 'public/'.$encoded, '/public/'.$encoded];
        if (! User::whereIn('image', $references)->exists()) {
            StoreFiles::delete($relative);
        }
    }

    public static function discard(string $stored): void
    {
        if (preg_match('~^public/uploads/users/profile-[0-9a-f-]+\.webp$~D', StoreFiles::common($stored))) {
            StoreFiles::delete($stored);
        }
    }
}
