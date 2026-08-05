<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive amendment to `payout_events` (data-model.md §5).
 *
 * Adds transition lifecycle/processing evidence while preserving the global
 * idempotency-key uniqueness already present on the scaffold table. Payloads
 * carry only sanitized transition metadata — never payout credentials.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_events', function (Blueprint $table) {
            // When the represented transition occurred (distinct from row insert).
            $table->timestamp('occurred_at')->nullable()->after('event_type');

            // PayoutEventProcessingStatus: processed, ignored, failed.
            $table->string('processing_status', 16)->default('processed')->after('payload');

            $table->timestamp('processed_at')->nullable()->after('processing_status');
            $table->text('failure_message')->nullable()->after('processed_at');

            $table->index(['tenant_id', 'payout_id', 'processing_status']);
        });
    }

    public function down(): void
    {
        Schema::table('payout_events', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'payout_id', 'processing_status']);
            $table->dropColumn([
                'occurred_at',
                'processing_status',
                'processed_at',
                'failure_message',
            ]);
        });
    }
};
