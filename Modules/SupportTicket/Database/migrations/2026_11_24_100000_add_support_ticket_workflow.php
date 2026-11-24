<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('parent_ticket_id')->nullable()->constrained('support_tickets')->nullOnDelete();
            $table->string('reviewed_by_type')->nullable();
            $table->tinyInteger('topic')->default(1);
            $table->unsignedInteger('version')->default(1);
            $table->string('idempotency_key', 64)->nullable();
            $table->string('submission_hash', 64)->nullable();
            $table->timestamp('first_response_due_at')->nullable();
            $table->timestamp('resolution_due_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('first_response_breached_at')->nullable();
            $table->timestamp('resolution_breached_at')->nullable();
            $table->unique(['tenant_id', 'creator_id', 'idempotency_key'], 'support_ticket_idempotency');
            $table->index(['status', 'first_response_due_at'], 'support_ticket_response_due');
            $table->index(['status', 'resolution_due_at'], 'support_ticket_resolution_due');
        });

        Schema::create('support_ticket_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->nullableMorphs('actor');
            $table->tinyInteger('type');
            $table->json('details')->nullable();
            $table->timestamp('created_at');
            $table->index(['ticket_id', 'id']);
        });

        Schema::create('support_ticket_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('activity_id')->constrained('support_ticket_activities')->cascadeOnDelete();
            $table->unsignedBigInteger('recipient_id');
            $table->string('recipient_type');
            $table->string('event');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['activity_id', 'recipient_id', 'recipient_type'], 'support_outbox_recipient');
            $table->index(['delivered_at', 'available_at', 'id'], 'support_outbox_next');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_outbox');
        Schema::dropIfExists('support_ticket_activities');

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropUnique('support_ticket_idempotency');
            $table->dropIndex('support_ticket_response_due');
            $table->dropIndex('support_ticket_resolution_due');
            $table->dropConstrainedForeignId('order_id');
            $table->dropConstrainedForeignId('parent_ticket_id');
            $table->dropColumn([
                'reviewed_by_type', 'topic', 'version', 'idempotency_key', 'submission_hash',
                'first_response_due_at', 'resolution_due_at', 'first_responded_at', 'resolved_at',
                'closed_at', 'escalated_at', 'first_response_breached_at', 'resolution_breached_at',
            ]);
        });
    }
};
