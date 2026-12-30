<?php

namespace App\Support;

/**
 * Secret fields (API keys, passwords, tokens) are never sent back to the browser.
 * The form shows an empty field with this placeholder; submitting it blank keeps
 * the stored value.
 */
class SecretInput
{
    public const PLACEHOLDER = 'Saved — leave blank to keep';

    /** Drops blank secret fields from the input so an update leaves those columns alone. */
    public static function keepIfBlank(array $input, array $fields): array
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $input) && trim((string) $input[$field]) === '') {
                unset($input[$field]);
            }
        }

        return $input;
    }
}
