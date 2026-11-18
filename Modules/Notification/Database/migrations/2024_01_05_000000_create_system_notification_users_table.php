<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('system_notification_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_notification_id')
                ->constrained('system_notifications')
                ->cascadeOnDelete();

            // Polymorphic user relationship (User, TenantAdmin, Admin, etc.)
            $table->unsignedBigInteger('user_id')->index();
            $table->string('user_type')->index();

            // Per-user notification status
            $table->string('channel')->default('database')->index(); // database, email, sms, fcm
            $table->string('status')->default('pending')->index(); // pending, sent, failed
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();

            $table->timestamps();

            // Unique constraint: one notification per user per channel
            $table->unique(['system_notification_id', 'user_id', 'user_type', 'channel'], 'sys_notif_user_unique');

            // Indexes for common queries
            $table->index(['user_id', 'user_type', 'read_at']);
            $table->index(['user_id', 'user_type', 'status']);
            $table->index(['system_notification_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_notification_users');
    }
};
