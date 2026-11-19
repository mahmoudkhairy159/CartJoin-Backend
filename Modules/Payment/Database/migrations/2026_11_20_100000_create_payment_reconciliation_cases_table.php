<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reconciliation_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->unsignedTinyInteger('kind');
            $table->string('subject_key', 90);
            $table->unsignedTinyInteger('state');
            $table->string('reason', 80);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('payment_intent_id')->nullable();
            $table->unsignedBigInteger('payment_event_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('refund_id')->nullable();
            $table->unsignedTinyInteger('provider')->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('opened_at');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'kind', 'subject_key'], 'payment_recon_subject');
            $table->index(['tenant_id', 'state', 'due_at', 'id'], 'payment_recon_due');
        });

        Schema::create('payment_reconciliation_case_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('payment_reconciliation_cases')->cascadeOnDelete();
            $table->unsignedTinyInteger('type');
            $table->string('reason', 80);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->char('event_key', 64)->nullable();
            $table->char('fingerprint', 64)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at');

            $table->unique(['tenant_id', 'case_id', 'event_key'], 'payment_recon_event_key');
            $table->index(['tenant_id', 'case_id', 'id'], 'payment_recon_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reconciliation_case_events');
        Schema::dropIfExists('payment_reconciliation_cases');
    }
};
