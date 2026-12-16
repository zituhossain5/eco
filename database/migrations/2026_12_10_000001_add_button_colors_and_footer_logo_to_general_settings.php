<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('general_settings', function (Blueprint $table) {
            $table->string('primary_button_bg', 7)->nullable();
            $table->string('primary_button_text', 7)->nullable();
            $table->string('secondary_button_bg', 7)->nullable();
            $table->string('secondary_button_text', 7)->nullable();
            $table->string('footer_logo', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('general_settings', function (Blueprint $table) {
            $table->dropColumn(['primary_button_bg', 'primary_button_text', 'secondary_button_bg', 'secondary_button_text', 'footer_logo']);
        });
    }
};
