<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T019 — wallet_audit_events (append-only durable evidence).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('wallet_account_id')->nullable();
            $table->string('actor_guard', 32)->nullable();
            $table->nullableMorphs('actor');
            $table->string('action', 64);
            $table->unsignedTinyInteger('outcome');
            $table->string('target_type', 64)->nullable();
            $table->string('target_public_id', 191)->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->string('source_event_key', 191)->nullable();
            $table->string('idempotency_key', 191)->nullable();
            $table->string('correlation_id', 191)->nullable();
            $table->string('before_status', 32)->nullable();
            $table->string('after_status', 32)->nullable();
            $table->string('reason_code', 64)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamp('occurred_at');
            // Append-only: created_at only (the model declares UPDATED_AT = null).
            $table->timestamp('created_at')->nullable();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->index(['tenant_id', 'action', 'occurred_at'], 'wae_tenant_action_occurred_index');
            $table->index(['tenant_id', 'wallet_account_id', 'occurred_at'], 'wae_tenant_account_occurred_index');
            $table->index(['tenant_id', 'correlation_id'], 'wae_tenant_correlation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_audit_events');
    }
};
