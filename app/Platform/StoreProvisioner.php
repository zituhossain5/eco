<?php

namespace App\Platform;

use App\Access\StoreRoles;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Throwable;

/**
 * Builds a new, empty store database: the schema every store shares, the reference
 * rows a store needs to work (delivery areas, order statuses, permissions, the
 * ready-made staff roles) and its own general settings row. Nothing from
 * another store (orders, customers, credentials) is ever copied.
 *
 * Both files come from `php artisan store:dump-schema`.
 */
class StoreProvisioner
{
    private string $schemaPath;

    private string $starterPath;

    public function __construct(?string $schemaPath = null, ?string $starterPath = null)
    {
        $this->schemaPath = $schemaPath ?? database_path('schema/store-schema.sql');
        $this->starterPath = $starterPath ?? database_path('schema/store-starter-data.sql');
    }

    /** Loads schema, starter rows and the settings row. On failure, drops what it created and rethrows. */
    /**
     * The payment, courier and SMS settings pages read one row per gateway.
     * Each starts switched off with no credentials; the store owner fills them in.
     */
    private function insertBlankGateways(\Illuminate\Database\Connection $db): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];

        foreach (['bkash', 'shurjopay', 'uddoktapay', 'aamarpay'] as $type) {
            $db->table('payment_gateways')->insert(['type' => $type, 'status' => 0] + $now);
        }
        foreach (['steadfast', 'pathao', 'redx'] as $type) {
            $db->table('courierapis')->insert(['type' => $type, 'status' => 0] + $now);
        }
        // Same fixed BulkSMSBD settings the SMS page saves (ApiIntegrationController::sms_update).
        $db->table('sms_gateways')->insert([
            'gateway_name' => 'BulkSMSBD',
            'url' => 'http://bulksmsbd.net/api/smsapi',
            'method' => 'GET',
            'param_api_key' => 'api_key',
            'param_phone' => 'number',
            'param_message' => 'message',
            'param_senderid' => 'senderid',
            'extra_params' => '{"type":"text"}',
            'success_check' => '202',
            'auth_type' => 'none',
            'status' => 0,
        ] + $now);
    }

    public function provision(string $connection, string $storeName): void
    {
        $db = DB::connection($connection);
        if ($this->objectCount($db) > 0) {
            throw new RuntimeException("Database {$db->getDatabaseName()} is not empty; a new store needs an empty database.");
        }

        try {
            foreach ([$this->schemaPath, $this->starterPath] as $file) {
                foreach (static::statements((string) file_get_contents($file)) as $statement) {
                    $db->unprepared($statement);
                }
            }
            StoreRoles::install($db);

            $db->table('general_settings')->insert([
                'name' => $storeName,
                'white_logo' => '',
                'dark_logo' => '',
                'favicon' => '',
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // The storefront layout reads one contacts row (contacts.id has no auto-increment).
            $db->table('contacts')->insert([
                'id' => 1, 'phone' => '', 'email' => '', 'address' => '', 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->insertBlankGateways($db);
        } catch (Throwable $e) {
            $this->rollback($connection);
            throw $e;
        }
    }

    /** First staff account of a new store, with the Admin role. Returns the user id. */
    public function createOwner(string $connection, string $name, string $email, string $password): int
    {
        $db = DB::connection($connection);
        $userId = $db->table('users')->insertGetId([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'status' => 1,
            'role' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = $db->table('roles')->where('name', 'Admin')->where('guard_name', 'admin')->value('id');
        if ($roleId) {
            $db->table('model_has_roles')->insert([
                'role_id' => $roleId,
                'model_type' => \App\Models\User::class,
                'model_id' => $userId,
            ]);
        }

        return $userId;
    }

    /** Drops every table and view. Only for a database this class found empty and filled. */
    public function rollback(string $connection): void
    {
        $db = DB::connection($connection);
        $objects = $db->select('SELECT TABLE_NAME AS name, TABLE_TYPE AS type FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($objects as $object) {
            $db->statement(($object->type === 'VIEW' ? 'DROP VIEW IF EXISTS ' : 'DROP TABLE IF EXISTS ').'`'.$object->name.'`');
        }
        $db->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /**
     * Splits a dump into statements at a ";" that ends a line. The dump writes
     * data values with \n escapes, so a line can only end inside a statement in
     * CREATE TABLE text, where lines end in "," or "(".
     */
    public static function statements(string $sql): array
    {
        $statements = [];
        foreach (preg_split('/;[ \t]*\r?\n/', $sql."\n") as $chunk) {
            $lines = array_filter(preg_split('/\r?\n/', $chunk), fn ($line) => ! str_starts_with(ltrim($line), '--'));
            $statement = trim(implode("\n", $lines));
            if ($statement !== '') {
                $statements[] = rtrim($statement, ';');
            }
        }

        return $statements;
    }

    private function objectCount(Connection $db): int
    {
        return (int) $db->selectOne('SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->c;
    }
}
