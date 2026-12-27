<?php

namespace App\Platform;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;

/**
 * Credential columns of a store database. They are TEXT and hold values made by
 * Crypt::encryptString (the models read them through Laravel's "encrypted" cast).
 */
class SecretColumns
{
    public const COLUMNS = [
        'sms_gateways' => ['api_key', 'auth_value', 'password_g'],
        'courierapis' => ['api_key', 'secret_key', 'client_secret', 'password', 'token'],
        'payment_gateways' => ['app_key', 'app_secret', 'password'],
        'facebook_capi_settings' => ['access_token'],
        'facebook_page_settings' => ['page_access_token'],
        'ads_analytics_settings' => ['access_token', 'app_secret', 'client_secret', 'refresh_token'],
    ];

    /** Encrypts every non-empty value that is not encrypted yet; safe to run again. Returns values changed. */
    public static function encryptExisting(Connection $db): int
    {
        return static::rewrite($db, function (string $value): ?string {
            return static::isEncrypted($value) ? null : Crypt::encryptString($value);
        });
    }

    /** The reverse, for a rollback: decrypts every encrypted value. */
    public static function decryptExisting(Connection $db): int
    {
        return static::rewrite($db, function (string $value): ?string {
            return static::isEncrypted($value) ? Crypt::decryptString($value) : null;
        });
    }

    public static function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    /** $change returns the new value, or null to leave the value as it is. */
    private static function rewrite(Connection $db, callable $change): int
    {
        $changed = 0;
        foreach (self::COLUMNS as $table => $columns) {
            $schema = $db->getSchemaBuilder();
            if (! $schema->hasTable($table)) {
                continue;
            }
            $columns = array_values(array_filter($columns, fn ($column) => $schema->hasColumn($table, $column)));
            foreach ($db->table($table)->select(array_merge(['id'], $columns))->orderBy('id')->get() as $row) {
                $updates = [];
                foreach ($columns as $column) {
                    $value = $row->{$column};
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $new = $change((string) $value);
                    if ($new !== null) {
                        $updates[$column] = $new;
                    }
                }
                if ($updates) {
                    $db->table($table)->where('id', $row->id)->update($updates);
                    $changed += count($updates);
                }
            }
        }

        return $changed;
    }
}
