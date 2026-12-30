<?php

use App\Platform\SecretColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Payment, SMS, courier and Facebook credentials: columns widened to TEXT (an
 * encrypted value is much longer than the plain one) and existing values
 * encrypted. Safe to run again: values already encrypted are left alone.
 *
 * Rollback decrypts the values; the columns stay TEXT. To return to the exact
 * old schema, restore the database backup taken before this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (SecretColumns::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $present = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($table, $column)));
            Schema::table($table, function (Blueprint $blueprint) use ($present) {
                foreach ($present as $column) {
                    $blueprint->text($column)->nullable()->change();
                }
            });
        }

        SecretColumns::encryptExisting(DB::connection($this->getConnection()));
    }

    public function down(): void
    {
        SecretColumns::decryptExisting(DB::connection($this->getConnection()));
    }
};
