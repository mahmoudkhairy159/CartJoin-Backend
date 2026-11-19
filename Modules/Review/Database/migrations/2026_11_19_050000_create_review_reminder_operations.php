<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_delivery_requests', function (Blueprint $table): void {
            $table->tinyInteger('source_version')->nullable();
            $table->tinyInteger('baseline_kind')->nullable(); // 1 receipt, 2 event, 3 scheduling-only baseline.
            $table->timestamp('baseline_at')->nullable();
            $table->unsignedBigInteger('recipient_user_id')->nullable();
            $table->char('contact_fingerprint', 64)->nullable();
            $table->string('consent_notice_version', 30)->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->unique(['id', 'tenant_id'], 'review_request_tenant_identity');
        });
        Schema::create('review_reminder_work', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('request_id');
            $table->tinyInteger('channel');
            $table->tinyInteger('status')->default(1);
            $table->tinyInteger('reason')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('accepted_test_at')->nullable();
            $table->timestamp('in_app_available_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_id', 'channel'], 'review_reminder_channel_unique');
            $table->unique(['id', 'tenant_id', 'request_id'], 'review_reminder_work_identity');
            $table->foreign(['request_id', 'tenant_id'], 'review_reminder_request_tenant_fk')->references(['id', 'tenant_id'])->on('review_delivery_requests')->cascadeOnDelete();
            $table->index(['tenant_id', 'status', 'available_at', 'id'], 'review_reminder_due');
        });
        Schema::create('review_reminder_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('work_id');
            $table->unsignedBigInteger('request_id');
            $table->tinyInteger('action'); // 1 processing attempt, 2 reasoned operator retry.
            $table->tinyInteger('outcome')->nullable();
            $table->tinyInteger('reason')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('operator_reason', 500)->nullable();
            $table->string('error_class', 180)->nullable();
            $table->timestamp('created_at');
            $table->foreign(['request_id', 'tenant_id'], 'review_reminder_attempt_request_fk')->references(['id', 'tenant_id'])->on('review_delivery_requests')->cascadeOnDelete();
            $table->foreign(['work_id', 'tenant_id', 'request_id'], 'review_reminder_attempt_work_fk')
                ->references(['id', 'tenant_id', 'request_id'])->on('review_reminder_work')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reminder_attempts');
        Schema::dropIfExists('review_reminder_work');
        Schema::table('review_delivery_requests', function (Blueprint $table): void {
            $table->dropUnique('review_request_tenant_identity');
            $table->dropColumn(['source_version', 'baseline_kind', 'baseline_at', 'recipient_user_id', 'contact_fingerprint', 'consent_notice_version', 'deadline_at']);
        });
    }
};
