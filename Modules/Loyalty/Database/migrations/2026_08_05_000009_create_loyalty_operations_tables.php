<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operational tables: queued exports, restricted risk alerts, durable audit
 * events, and notification deduplication. All closed-set fields are positive
 * tinyInteger enums; toggles are tinyInteger 0|1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_exports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->nullableMorphs('requester');
            $table->tinyInteger('report_type')->unsigned()->default(1); // 1=transactions,2=accounts,3=liability,4=adjustments
            $table->json('filters')->nullable();
            $table->tinyInteger('status')->unsigned()->default(1); // ExportStatus
            $table->string('storage_disk', 64)->default('local');
            $table->string('storage_path')->nullable();
            $table->string('checksum', 128)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'requester_id', 'requester_type']);
        });

        Schema::create('loyalty_risk_alerts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('loyalty_account_id')->nullable()->constrained('loyalty_accounts')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable(); // soft ref
            $table->unsignedBigInteger('refund_id')->nullable(); // soft ref
            $table->foreignId('adjustment_request_id')->nullable()->constrained('loyalty_adjustment_requests')->cascadeOnDelete();
            $table->tinyInteger('type')->unsigned()->default(1); // 1=negative_breach,2=refund_abuse,3=velocity,4=manual
            $table->tinyInteger('severity')->unsigned()->default(1); // 1=low,2=medium,3=high
            $table->tinyInteger('status')->unsigned()->default(1); // RiskAlertStatus
            $table->json('evidence')->nullable();
            $table->nullableMorphs('assigned');
            $table->nullableMorphs('resolver');
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'type', 'severity']);
            $table->index(['tenant_id', 'loyalty_account_id']);
        });

        Schema::create('loyalty_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('actor_guard', 32)->nullable();
            $table->nullableMorphs('actor');
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->string('target_public_id', 64)->nullable();
            $table->string('correlation_id', 128)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['tenant_id', 'action', 'occurred_at']);
            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->index(
                ['tenant_id', 'target_type', 'target_public_id'],
                'lae_tenant_target_idx'
            );
            $table->index(['tenant_id', 'correlation_id']);
        });

        Schema::create('loyalty_notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('source_event_key', 180);
            $table->string('template_key', 100);
            $table->tinyInteger('status')->unsigned()->default(1); // NotificationDeliveryStatus
            $table->timestamps();

            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->unique(
                ['tenant_id', 'source_event_key', 'template_key'],
                'lnd_tenant_event_tmpl_uq'
            );
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_notification_deliveries');
        Schema::dropIfExists('loyalty_audit_events');
        Schema::dropIfExists('loyalty_risk_alerts');
        Schema::dropIfExists('loyalty_exports');
    }
};
