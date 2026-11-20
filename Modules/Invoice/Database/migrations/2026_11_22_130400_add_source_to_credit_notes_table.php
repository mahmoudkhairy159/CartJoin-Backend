<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 3: credit notes gain a source. REFUND (existing rows,
 * backfilled) keeps `refund_id`; ORDER_CANCELLATION carries the cancelled
 * `order_id` instead and has no refund row at all.
 *
 * - `source_id` participates in the UNIQUE (source_type, source_id)
 *   idempotency guard for both sources (NULLs never collide).
 * - `refund_id` becomes nullable but keeps its own unique index, so a
 *   refund still can never produce two credit notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $table): void {
            // CreditNoteSource int-backed enum: refund=1, order_cancellation=2.
            // Existing rows are refund credit notes, so the backfill default is 1.
            $table->unsignedTinyInteger('source_type')->default(1)->after('invoice_id');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->unique(['source_type', 'source_id'], 'credit_notes_source_unique');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'credit_notes_tenant_source_idx');
        });

        // Backfill: every existing credit note was issued from a settled refund.
        // `source_type` came from the column default (1); `source_id` is now
        // stamped with the row's own `refund_id` so the (source_type, source_id)
        // idempotency index covers legacy rows too.
        DB::table('credit_notes')
            ->whereNull('source_id')
            ->whereNotNull('refund_id')
            ->update(['source_id' => DB::raw('refund_id')]);

        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->dropIndex('credit_notes_tenant_source_idx');
            $table->dropUnique('credit_notes_source_unique');
            $table->dropColumn(['source_type', 'source_id']);
        });

        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_id')->nullable(false)->change();
        });
    }
};
