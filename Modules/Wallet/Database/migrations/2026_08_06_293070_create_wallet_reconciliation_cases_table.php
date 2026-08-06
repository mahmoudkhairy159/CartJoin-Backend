<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T018 — wallet_reconciliation_cases (mismatch/recovery investigation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_reconciliation_cases', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('wallet_account_id')->nullable();
            $table->unsignedTinyInteger('case_type');
            $table->unsignedTinyInteger('severity');
            $table->unsignedTinyInteger('status')->default(1); // OPEN
            $table->string('deduplication_key', 191);
            $table->decimal('expected_amount', 10, 2)->nullable();
            $table->decimal('actual_amount', 10, 2)->nullable();
            $table->decimal('difference_amount', 10, 2)->nullable();
            $table->json('evidence');
            $table->nullableMorphs('assigned_to', 'wrc_assigned_to_idx');
            $table->text('resolution_note')->nullable();
            $table->unsignedBigInteger('compensating_ledger_entry_id')->nullable();
            $table->timestamp('detected_at');
            $table->timestamp('last_detected_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');
            // Short FK name: default auto-name is exactly 64 chars.
            $table->foreign('compensating_ledger_entry_id', 'wrc_compensating_ledger_fk')
                ->references('id')
                ->on('wallet_ledger_entries')
                ->onDelete('restrict');

            $table->unique(['tenant_id', 'deduplication_key'], 'wrc_tenant_dedup_unique');
            $table->unique('public_id', 'wrc_public_id_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'wrc_tenant_status_created_index');
            $table->index(['tenant_id', 'wallet_account_id'], 'wrc_tenant_account_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_reconciliation_cases');
    }
};
