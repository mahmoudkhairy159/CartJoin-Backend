<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gift_card_transactions', function (Blueprint $table): void {
            $table->index(['tenant_id', 'entry_type', 'created_at'], 'gc_movement_security_window');
        });
        Schema::create('gift_card_reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('operation_key', 90);
            $table->tinyInteger('status')->default(1);
            $table->dateTime('as_of');
            $table->unsignedBigInteger('requested_by_id')->nullable();
            $table->string('requested_by_type', 30)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('cards_checked')->default(0);
            $table->unsignedInteger('finding_count')->default(0);
            $table->json('liability')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'operation_key'], 'gc_run_operation');
            $table->index(['tenant_id', 'status', 'as_of'], 'gc_run_scope');
        });

        Schema::create('gift_card_operation_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->tinyInteger('kind');
            $table->tinyInteger('status')->default(1);
            $table->tinyInteger('severity');
            $table->string('rule', 90);
            $table->string('fingerprint', 64);
            $table->uuid('card_public_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('refund_id')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->decimal('expected_amount', 10, 2)->nullable();
            $table->decimal('actual_amount', 10, 2)->nullable();
            $table->json('evidence');
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->string('assignee_type', 30)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('notification_sequence')->default(0);
            $table->timestamp('notification_due_at')->nullable();
            $table->timestamp('notification_sent_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->foreignId('last_run_id')->nullable()->constrained('gift_card_reconciliation_runs')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'kind', 'fingerprint'], 'gc_case_identity');
            $table->index(['tenant_id', 'kind', 'status', 'last_seen_at'], 'gc_case_scope');
            $table->index(['tenant_id', 'notification_due_at'], 'gc_case_notify');
        });

        Schema::create('gift_card_case_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('gift_card_operation_cases')->cascadeOnDelete();
            $table->string('action', 35);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 30)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'case_id', 'id'], 'gc_case_history');
        });

        Schema::create('gift_card_case_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('gift_card_operation_cases')->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('recipient_type', 30);
            $table->unsignedBigInteger('recipient_id');
            $table->timestamps();
            $table->unique(['case_id', 'sequence', 'recipient_type', 'recipient_id'], 'gc_case_recipient');
        });

        Schema::create('gift_card_reconciliation_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('gift_card_reconciliation_runs')->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('gift_card_operation_cases')->cascadeOnDelete();
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['run_id', 'case_id'], 'gc_run_case');
            $table->index(['tenant_id', 'run_id', 'id'], 'gc_finding_scope');
        });

        Schema::create('gift_card_proof_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('network_fingerprint', 64)->nullable();
            $table->uuid('card_public_id')->nullable();
            $table->string('operation', 10);
            $table->string('outcome', 10);
            $table->timestamp('occurred_at');
            $table->index(['tenant_id', 'outcome', 'occurred_at'], 'gc_proof_window');
            $table->index(['tenant_id', 'occurred_at'], 'gc_proof_retention');
        });

        Schema::create('gift_card_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('actor_id');
            $table->tinyInteger('status')->default(1);
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'expires_at'], 'gc_export_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_exports');
        Schema::dropIfExists('gift_card_proof_events');
        Schema::dropIfExists('gift_card_reconciliation_findings');
        Schema::dropIfExists('gift_card_case_notifications');
        Schema::dropIfExists('gift_card_case_events');
        Schema::dropIfExists('gift_card_operation_cases');
        Schema::dropIfExists('gift_card_reconciliation_runs');
        Schema::table('gift_card_transactions', function (Blueprint $table): void {
            $table->dropIndex('gc_movement_security_window');
        });
    }
};
