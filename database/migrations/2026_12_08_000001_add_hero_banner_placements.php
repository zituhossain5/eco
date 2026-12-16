<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banner_categories', function (Blueprint $table) {
            $table->string('placement_key', 32)->nullable()->unique()->after('name');
        });

        foreach (['hero_top' => 'Hero Top Banner', 'hero_bottom' => 'Hero Bottom Banner'] as $key => $name) {
            $existing = DB::table('banner_categories')->where('name', $name)->first();
            if ($existing) {
                DB::table('banner_categories')->where('id', $existing->id)
                    ->update(['placement_key' => $key, 'status' => 1, 'updated_at' => now()]);
            } else {
                DB::table('banner_categories')->insert([
                    'name' => $name, 'placement_key' => $key, 'status' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Preserve categories and their banner assignments on rollback.
        Schema::table('banner_categories', function (Blueprint $table) {
            $table->dropUnique(['placement_key']);
            $table->dropColumn('placement_key');
        });
    }
};
