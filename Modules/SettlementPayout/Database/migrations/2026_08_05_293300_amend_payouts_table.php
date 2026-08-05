<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive amendment to `payouts` (data-model.md §4).
 *
 * Adds the destination snapshot, idempotency, manual-transfer evidence, and
 * the full PayoutStatus lifecycle (pending/processing/held/paid/failed/
 * cancelled). The existing settlement_id is retained (nullable at the DB
 * level for safety) but the service validates same-scope linkage for the MVP.
 * Money remains decimal(12,2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            // Widen the scaffold enum to a string so `held` can be stored.
            $table->string('status', 32)->default('pending')->change();

            $table->string('payout_number', 64)->nullable()->after('id');

            // Soft cross-module reference to vendor_payout_accounts.
            $table->unsignedBigInteger('vendor_payout_account_id')->nullable()->after('settlement_id');

            // Masked destination snapshot (provider + holder label + masked reference).
            $table->json('destination_snapshot')->nullable()->after('vendor_payout_account_id');

            // Platform-generated stable idempotency key.
            $table->string('idempotency_key', 191)->nullable()->after('destination_snapshot');

            // Manual transfer evidence (provider_reference renamed concept is
            // represented by transfer_reference; keep provider_reference for
            // backward compatibility with the scaffold column).
            $table->string('transfer_reference')->nullable()->after('provider_reference');
            $table->timestamp('transferred_at')->nullable()->after('transfer_reference');
            $table->string('proof_reference')->nullable()->after('transferred_at');
            $table->text('note')->nullable()->after('proof_reference');

            // Sanitized failure context.
            $table->string('failure_code')->nullable()->after('note');
            $table->text('failure_reason')->nullable()->after('failure_code');

            // Lifecycle evidence timestamps.
            $table->timestamp('processing_at')->nullable()->after('paid_at');
            $table->timestamp('held_at')->nullable()->after('processing_at');
            $table->timestamp('failed_at')->nullable()->after('held_at');
            $table->timestamp('cancelled_at')->nullable()->after('failed_at');

            // Platform/tenant finance actor that placed a hold.
            $table->nullableMorphs('held_by');
            $table->text('hold_reason')->nullable()->after('held_at');

            $table->unique(['tenant_id', 'payout_number']);
            // One payout per settlement in the MVP.
            $table->unique(['tenant_id', 'settlement_id'], 'payouts_settlement_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'payouts_idempotency_unique');

            $table->index(['tenant_id', 'vendor_id', 'status']);
            $table->index(['tenant_id', 'status', 'processing_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'status', 'processing_at']);
            $table->dropIndex(['tenant_id', 'vendor_id', 'status']);
            $table->dropUnique('payouts_idempotency_unique');
            $table->dropUnique('payouts_settlement_unique');
            $table->dropUnique(['tenant_id', 'payout_number']);

            $table->dropMorphs('held_by');

            $table->dropColumn([
                'payout_number',
                'vendor_payout_account_id',
                'destination_snapshot',
                'idempotency_key',
                'transfer_reference',
                'transferred_at',
                'proof_reference',
                'note',
                'failure_code',
                'failure_reason',
                'processing_at',
                'held_at',
                'failed_at',
                'cancelled_at',
                'hold_reason',
            ]);

            $table->enum('status', ['pending', 'processing', 'paid', 'failed', 'cancelled'])->default('pending')->change();
        });
    }
};
