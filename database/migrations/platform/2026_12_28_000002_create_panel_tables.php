<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The system admin panel (Phase 4). Platform database only:
 * php artisan migrate --database=platform --path=database/migrations/platform
 */
return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $schema = Schema::connection('platform');

        $schema->table('platform_users', function (Blueprint $table) {
            // Empty until the person opens the invitation link and chooses one.
            $table->string('password')->nullable()->change();
            $table->text('two_factor_secret')->nullable()->after('password');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            // The last 30-second step a code was used for, so a code works once.
            $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
            $table->json('two_factor_recovery_codes')->nullable()->after('two_factor_last_step');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });

        // One-time links to choose a password, for a system account or a store account.
        $schema->create('invitations', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->foreignId('platform_user_id')->nullable()->constrained('platform_users')->cascadeOnDelete();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants')->cascadeOnDelete();
            // users.id in that store's own database
            $table->unsignedBigInteger('store_user_id')->nullable();
            $table->string('email', 191);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();
        });

        // Only added to, never changed or deleted by the app. No foreign keys: a line outlives
        // the store and the person it is about.
        $schema->create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id')->nullable();
            $table->enum('actor_type', ['system', 'store', 'command', 'guest']);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 191);
            // Done by a system account inside the store's dashboard ("Log in as merchant")
            $table->boolean('via_support')->default(false);
            $table->string('action', 60);
            $table->string('subject', 191)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['merchant_id', 'id']);
            $table->index('action');
        });

        // "Log in as merchant": the one-time link and the visit that follows it.
        $schema->create('support_logins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('platform_user_id')->constrained('platform_users')->restrictOnDelete();
            $table->unsignedBigInteger('store_user_id');
            $table->string('reason', 500);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('token_expires_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        // Where stores pay and how they reach support; .env is the fallback.
        $schema->create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('platform');
        foreach (['platform_settings', 'support_logins', 'activity_logs', 'invitations'] as $table) {
            $schema->dropIfExists($table);
        }
        $schema->table('platform_users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_step', 'two_factor_recovery_codes', 'last_login_at']);
        });
    }
};
