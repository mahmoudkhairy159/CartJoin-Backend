<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T015 — wallet_adjustment_requests (maker-checker manual adjustment lifecycle).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_adjustment_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('wallet_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedTinyInteger('direction'); // WalletAdjustmentDirection
            $table->decimal('amount', 10, 2);
            $table->unsignedTinyInteger('status')->default(1); // WalletAdjustmentStatus::PENDING
            $table->string('reason_code', 64);
            $table->text('note');
            $table->string('evidence_path')->nullable();
            $table->string('idempotency_key', 191);
            $table->char('payload_hash', 64);
            $table->nullableMorphs('requested_by', 'wadj_requested_by_idx');
            $table->nullableMorphs('decided_by', 'wadj_decided_by_idx');
            $table->text('decision_note')->nullable();
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('ledger_entry_id')->references('id')->on('wallet_ledger_entries')->onDelete('restrict');

            $table->unique(['tenant_id', 'idempotency_key'], 'wallet_adj_tenant_idempotency_unique');
            $table->unique('public_id', 'wallet_adj_public_id_unique');
            $table->unique('ledger_entry_id', 'wallet_adj_ledger_entry_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'wallet_adj_tenant_status_created_index');
            $table->index(['tenant_id', 'wallet_account_id', 'status'], 'wallet_adj_tenant_account_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_adjustment_requests');
    }
};
