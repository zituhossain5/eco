<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        $schema = Schema::connection('platform');

        $schema->table('merchants', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->string('suspend_reason', 500)->nullable()->after('suspended_at');
            // What the store owner can open after the end date: only the subscription page
            // (closed), or every page to look at, without saving (view_only).
            $table->enum('expired_access', ['closed', 'view_only'])->default('closed')->after('suspend_reason');
        });

        $schema->create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedSmallInteger('length_count')->default(1);
            $table->enum('length_unit', ['day', 'month', 'year'])->default('year');
            // null = no limit
            $table->unsignedInteger('max_staff')->nullable();
            $table->unsignedInteger('max_products')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $schema->create('plan_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            // A name from App\Access\PermissionCatalog
            $table->string('permission', 100);
            $table->unique(['plan_id', 'permission']);
        });

        // One row per period. A row is never changed: a correction is a new row with replaces_id.
        $schema->create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->restrictOnDelete();
            // null = every menu item, no limits
            $table->foreignId('plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->date('starts_on');
            // The last usable day, Asia/Dhaka; null = no end date
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('price', 10, 2)->default(0);
            $table->enum('kind', ['paid', 'trial', 'manual', 'extension'])->default('manual');
            $table->string('reason', 500)->nullable();
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('subscriptions')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['merchant_id', 'starts_on']);
        });

        $schema->create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 10, 2);
            $table->string('transaction_id', 100)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            // Email of the store account that sent it; null when the system admin recorded it
            $table->string('submitted_by', 191)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            // Shown to the store owner, e.g. why it was rejected
            $table->string('decision_note', 500)->nullable();
            // The period this payment paid for: at most one
            $table->foreignId('subscription_id')->nullable()->unique()->constrained('subscriptions')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['method', 'transaction_id']);
            $table->index(['merchant_id', 'status']);
        });

        $schema->create('subscription_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedSmallInteger('days_before');
            $table->enum('channel', ['email', 'sms']);
            $table->timestamp('sent_at')->useCurrent();
            $table->unique(['subscription_id', 'days_before', 'channel'], 'subscription_reminders_once');
        });

        $this->openExistingStores();
    }

    /** Stores from before subscriptions stay open: one period without an end date, until real dates are set. */
    public function openExistingStores(): void
    {
        $db = DB::connection('platform');
        $stores = $db->table('merchants')
            ->whereNotIn('id', $db->table('subscriptions')->select('merchant_id'))->pluck('id');

        foreach ($stores as $id) {
            $db->table('subscriptions')->insert([
                'merchant_id' => $id,
                'starts_on' => now('Asia/Dhaka')->toDateString(),
                'kind' => 'manual',
                'reason' => 'Store from before subscriptions; dates not set yet.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('platform');
        foreach (['subscription_reminders', 'subscription_payments', 'subscriptions', 'plan_permissions', 'plans'] as $table) {
            $schema->dropIfExists($table);
        }
        $schema->table('merchants', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'suspend_reason', 'expired_access']));
    }
};
