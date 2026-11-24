<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('system_notification_id')->nullable()->constrained('system_notifications')->nullOnDelete();
            $table->unsignedTinyInteger('status');
            $table->unsignedTinyInteger('purpose');
            $table->unsignedTinyInteger('user_type');
            $table->unsignedTinyInteger('audience_mode');
            $table->json('user_ids')->nullable();
            $table->json('segment')->nullable();
            $table->json('channels');
            $table->string('notification_type', 30);
            $table->json('copy');
            $table->json('data')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('scheduled_by')->nullable();
            $table->unsignedTinyInteger('legacy_immediate')->default(0);
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->unsignedBigInteger('audience_max_id')->nullable();
            $table->unsignedBigInteger('audience_cursor')->default(0);
            $table->timestamp('audience_completed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->char('request_key', 64)->nullable()->unique();
            $table->char('request_hash', 64)->nullable();
            $table->unsignedInteger('recipient_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('notification_email_suppressions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('email_hash', 64);
            $table->unsignedTinyInteger('reason');
            $table->timestamps();
            $table->unique(['tenant_id', 'email_hash'], 'notification_email_suppression_scope');
        });

        Schema::create('notification_audience_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('criteria');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_audience_segments');
        Schema::dropIfExists('notification_email_suppressions');
        Schema::dropIfExists('notification_campaigns');
    }
};
