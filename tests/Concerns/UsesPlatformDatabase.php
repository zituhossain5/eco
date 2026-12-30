<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Brings the platform test database (bilaigho_platform_testing) up to date and
 * empties the merchant tables before and after each test.
 */
trait UsesPlatformDatabase
{
    protected function setUpPlatformDatabase(): void
    {
        Artisan::call('migrate', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
            '--force' => true,
        ]);
        $this->emptyPlatformTables();
    }

    protected function emptyPlatformTables(): void
    {
        foreach (['activity_logs', 'support_logins', 'invitations', 'platform_settings'] as $table) {
            DB::connection('platform')->table($table)->delete();
        }
        // Newest first: a period points at the older one it replaces.
        DB::connection('platform')->table('subscription_payments')->delete();
        DB::connection('platform')->table('subscriptions')->orderByDesc('id')->delete();
        DB::connection('platform')->table('plans')->delete();
        DB::connection('platform')->table('platform_users')->delete();
        DB::connection('platform')->table('merchant_permission_overrides')->delete();
        DB::connection('platform')->table('merchant_domains')->delete();
        DB::connection('platform')->table('merchants')->delete();
    }

    /** Creates the database if needed (local MySQL), on the same server as the tests. */
    protected function ensureDatabase(string $name): void
    {
        if (! str_ends_with($name, '_testing')) {
            throw new \RuntimeException("Refusing to create non-test database {$name}");
        }
        DB::connection('platform')->statement("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    /** Drops every table and view in a *_testing database. */
    protected function emptyDatabase(string $name): void
    {
        if (! str_ends_with($name, '_testing')) {
            throw new \RuntimeException("Refusing to empty non-test database {$name}");
        }
        $platform = DB::connection('platform');
        $objects = $platform->select('SELECT TABLE_NAME AS name, TABLE_TYPE AS type FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$name]);
        $platform->statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($objects as $object) {
            $kind = $object->type === 'VIEW' ? 'VIEW' : 'TABLE';
            $platform->statement("DROP {$kind} IF EXISTS `{$name}`.`{$object->name}`");
        }
        $platform->statement('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function tableCount(string $database): int
    {
        return (int) DB::connection('platform')->selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'",
            [$database]
        )->c;
    }

    /** Changes when any table, view, column or column type differs. */
    protected function schemaFingerprint(string $database): string
    {
        $platform = DB::connection('platform');
        $platform->statement('SET SESSION group_concat_max_len = 16777216');

        return (string) $platform->selectOne(
            "SELECT MD5(GROUP_CONCAT(CONCAT_WS(':', TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE) ORDER BY TABLE_NAME, ORDINAL_POSITION SEPARATOR ',')) AS f FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?",
            [$database]
        )->f;
    }

    /** Tables and views. */
    protected function objectCount(string $database): int
    {
        return (int) DB::connection('platform')->selectOne(
            'SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [$database]
        )->c;
    }

    /** One checksum per table: changes if any row in the database changes. */
    protected function databaseFingerprint(string $database): array
    {
        $platform = DB::connection('platform');
        $tables = $platform->select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME", [$database]);
        $sums = [];
        foreach ($tables as $table) {
            $row = $platform->selectOne("CHECKSUM TABLE `{$database}`.`{$table->name}`");
            $sums[$table->name] = $row->Checksum;
        }

        return $sums;
    }
}
