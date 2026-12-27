<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Platform database only:
 * php artisan migrate --database=platform --path=database/migrations/platform
 */
return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 63)->unique();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->string('db_database', 64);
            $table->string('db_host')->nullable();
            $table->string('db_port', 10)->nullable();
            $table->string('db_username')->nullable();
            $table->text('db_password')->nullable();
            // Folder name under storage for this store's private files; null = the
            // storage root as it was before the platform (Eco Earth BD only).
            $table->string('storage_key', 63)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('merchants');
    }
};
