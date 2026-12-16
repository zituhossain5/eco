<?php

namespace App\Support;

use Intervention\Image\Exception\NotReadableException;
use Intervention\Image\Facades\Image;

class WebpAnimation
{
    public static function decodes(string $path): bool
    {
        // GD decodes individual WebP frames but cannot open an animated WebP container.
        $header = @file_get_contents($path, false, null, 0, 21);
        if (strlen((string) $header) !== 21 || substr($header, 0, 4) !== 'RIFF'
            || substr($header, 8, 8) !== 'WEBPVP8X' || ! (ord($header[20]) & 0x02)) {
            return false;
        }

        $data = @file_get_contents($path);
        $size = strlen((string) $data);
        if ($size < 30 || unpack('V', $header, 4)[1] !== $size - 8) {
            return false;
        }

        $hasAnimationHeader = false;
        $hasFrame = false;
        for ($offset = 12; $offset + 8 <= $size; $offset = $end) {
            $tag = substr($data, $offset, 4);
            $length = unpack('V', $data, $offset + 4)[1];
            $end = $offset + 8 + $length + ($length % 2);
            if ($end > $size) {
                return false;
            }
            if ($tag === 'ANIM' && $length === 6) {
                $hasAnimationHeader = true;
            }
            if ($tag === 'ANMF') {
                if (! $hasAnimationHeader || $length <= 16 || ! self::decodesFrame(substr($data, $offset + 8, $length))) {
                    return false;
                }
                $hasFrame = true;
            }
        }

        return $hasFrame && $offset === $size;
    }

    private static function decodesFrame(string $frame): bool
    {
        $chunks = substr($frame, 16);
        if (str_starts_with($chunks, 'ALPH')) {
            // Alpha in a lossy frame needs a VP8X header with the frame's canvas dimensions.
            $chunks = 'VP8X'.pack('V', 10)."\x10\0\0\0".substr($frame, 6, 6).$chunks;
        }
        $payload = 'WEBP'.$chunks;

        try {
            Image::make('RIFF'.pack('V', strlen($payload)).$payload)->destroy();

            return true;
        } catch (NotReadableException) {
            return false;
        }
    }
}
