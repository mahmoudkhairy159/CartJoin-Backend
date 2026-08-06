<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T021 — Refund integration amendment.
 *
 * Adds a positive tinyInteger `destination` to refunds so an original-payment
 * refund is distinct from a Wallet store-credit refund. Existing rows default
 * to ORIGINAL_PAYMENT (1). Refund remains the authority for status/amount;
 * a Wallet destination becomes successful through Refund's internal-destination
 * path and dispatches RefundSucceeded so Wallet credits idempotently.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->unsignedTinyInteger('destination')->default(1)->after('status');
            $table->index(['tenant_id', 'destination', 'status'], 'refunds_tenant_destination_status_index');
        });

        // Backfill any pre-existing rows explicitly (default handles new ones).
        DB::table('refunds')->whereNull('destination')->orWhere('destination', 0)->update(['destination' => 1]);
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex('refunds_tenant_destination_status_index');
            $table->dropColumn('destination');
        });
    }
};
