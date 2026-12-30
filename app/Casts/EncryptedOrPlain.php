<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Stores a secret encrypted, like Laravel's "encrypted" cast, but reads a value that is
 * still plain text (typed in through phpMyAdmin, or left by an interrupted encryption run)
 * instead of failing the whole page. The next save through the model encrypts it.
 */
class EncryptedOrPlain implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            Log::warning('Secret stored as plain text; it is encrypted on the next save.', ['table' => $model->getTable(), 'column' => $key, 'id' => $model->getKey()]);

            return $value;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return Crypt::encryptString((string) $value);
    }
}
