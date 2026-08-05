<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive amendment to `settlement_lines` (data-model.md §3).
 *
 * Denormalizes vendor/currency scope for invariant enforcement, adds the
 * deterministic source-event identity that makes generation idempotent, and
 * records the line type/effective time/audit metadata. The existing
 * `source` morph is retained as a soft cross-module reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlement_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('vendor_id')->nullable()->after('tenant_id');

            $table->foreignId('currency_id')
                ->nullable()
                ->after('vendor_id')
                ->constrained('currencies')
                ->restrictOnDelete();

            // SettlementLineType enum: sale, commission, refund, return,
            // chargeback, fee, manual_adjustment, carry_forward.
            $table->string('line_type', 32)->default('commission')->after('amount');

            // Deterministic financial-effect identity (unique per tenant).
            $table->string('source_event_key', 191)->nullable()->after('line_type');

            // Period eligibility timestamp.
            $table->timestamp('effective_at')->nullable()->after('source_event_key');

            // Compensating linkage for carry-forward / clawback lines.
            $table->foreignId('original_settlement_line_id')
                ->nullable()
                ->after('effective_at')
                ->constrained('settlement_lines')
                ->nullOnDelete();

            $table->json('metadata')->nullable()->after('description');

            // One signed effect per source per tenant (idempotency control).
            $table->unique(['tenant_id', 'source_event_key'], 'settlement_lines_source_unique');

            $table->index(['tenant_id', 'settlement_id', 'line_type']);
            $table->index(['tenant_id', 'vendor_id', 'currency_id', 'effective_at']);
        });
    }

    public function down(): void
    {
        Schema::table('settlement_lines', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'vendor_id', 'currency_id', 'effective_at']);
            $table->dropIndex(['tenant_id', 'settlement_id', 'line_type']);
            $table->dropUnique('settlement_lines_source_unique');

            $table->dropForeign(['original_settlement_line_id']);
            $table->dropColumn([
                'vendor_id',
                'currency_id',
                'line_type',
                'source_event_key',
                'effective_at',
                'original_settlement_line_id',
                'metadata',
            ]);
        });
    }
};
