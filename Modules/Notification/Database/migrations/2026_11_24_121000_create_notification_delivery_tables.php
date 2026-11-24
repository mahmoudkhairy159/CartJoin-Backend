<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('system_notification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('system_notification_user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('notification_campaigns')->cascadeOnDelete();
            $table->unsignedBigInteger('recipient_id');
            $table->unsignedTinyInteger('recipient_type');
            $table->unsignedTinyInteger('channel');
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->string('purpose', 64)->nullable();
            $table->char('work_key', 64)->unique();
            $table->string('reason', 64)->nullable();
            $table->timestamp('available_at');
            $table->timestamp('expires_at');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at']);
            $table->index(['status', 'claimed_at']);
            $table->index(['campaign_id', 'status']);
            $table->index(['tenant_id', 'recipient_type', 'recipient_id', 'channel', 'purpose'], 'notification_delivery_recipient_purpose');
        });

        Schema::create('notification_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_delivery_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->char('destination_key', 64);
            $table->unsignedTinyInteger('status');
            $table->string('reason', 64)->nullable();
            $table->string('provider_reference', 255)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['notification_delivery_id', 'attempt_number', 'destination_key'], 'notification_delivery_attempt_key');
            $table->index(['notification_delivery_id', 'destination_key', 'status'], 'notification_delivery_destination_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_attempts');
        Schema::dropIfExists('notification_deliveries');
    }
};
