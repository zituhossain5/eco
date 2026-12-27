<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->create('merchant_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            // A name from App\Access\PermissionCatalog, e.g. "reports.profit_loss".
            $table->string('permission', 100);
            $table->boolean('allowed');
            $table->timestamps();
            $table->unique(['merchant_id', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('merchant_permission_overrides');
    }
};
