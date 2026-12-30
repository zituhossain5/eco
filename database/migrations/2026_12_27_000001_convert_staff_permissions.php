<?php

use App\Access\StoreRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Rows only, no table changes: gives existing roles the new permission names beside the
 * old ones and adds the ready-made staff roles. Rollback removes only what this added.
 */
return new class extends Migration
{
    public function up(): void
    {
        StoreRoles::install(DB::connection($this->getConnection()));
    }

    public function down(): void
    {
        StoreRoles::uninstall(DB::connection($this->getConnection()));
    }
};
