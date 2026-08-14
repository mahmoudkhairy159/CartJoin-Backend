<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only ledger: public identity, version linkage, signed before/after
 * balances, idempotency/source keys, reversal linkage, actor, effective time,
 * and reproducibility snapshot.
 *
 * type is a positive tinyInteger using LoyaltyTransactionType (1..15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->nullable();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('loyalty_account_id');
            $table->foreign('loyalty_account_id')->references('id')->on('loyalty_accounts')->onDelete('cascade');

            $table->unsignedBigInteger('program_version_id')->nullable(); // soft ref

            // LoyaltyTransactionType: positive integer-backed enum (1..15).
            $table->tinyInteger('type')->unsigned()->default(1);

            $table->integer('points');
            $table->bigInteger('balance_before')->nullable();
            $table->bigInteger('balance_after')->default(0);

            $table->string('idempotency_key', 128)->nullable();
            $table->string('source_event_key', 180)->nullable();
            $table->unsignedBigInteger('reversal_of_transaction_id')->nullable();

            // Polymorphic reference (order, refund, review, etc.)
            $table->nullableMorphs('reference');
            $table->nullableMorphs('actor');

            $table->timestamp('effective_at')->nullable();
            $table->json('calculation_snapshot')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamp('expires_at')->nullable();
            $table->string('notes')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'loyalty_account_id']);
            $table->index(['tenant_id', 'expires_at']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'source_event_key']);
            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->index(
                ['tenant_id', 'loyalty_account_id', 'effective_at', 'id'],
                'ltx_tenant_acct_eff_id_idx'
            );
            $table->index(['tenant_id', 'type', 'effective_at']);
            $table->index('reversal_of_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');
    }
};
