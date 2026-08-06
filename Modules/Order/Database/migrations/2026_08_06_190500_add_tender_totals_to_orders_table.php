<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T022 — Order integration amendment.
 *
 * Order must retain the pre-tender payable total separately from the external
 * Payment remainder. Adds immutable tender-breakdown columns so
 * `gift_card_total + wallet_total + external_payment_due = payable_total`
 * is always provable, and `grand_total` keeps its existing paid-by-customer
 * meaning. Existing rows backfill from `grand_total` (payable) with zero
 * gift-card/wallet/external so the invariant holds for historical data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('payable_total', 10, 2)->nullable()->after('grand_total');
            $table->decimal('gift_card_total', 10, 2)->default('0.00')->after('payable_total');
            $table->decimal('wallet_total', 10, 2)->default('0.00')->after('gift_card_total');
            $table->decimal('external_payment_due', 10, 2)->default('0.00')->after('wallet_total');
        });

        // Backfill: existing orders had no explicit tender split; the payable is
        // the grand total and everything was external.
        DB::table('orders')->whereNull('payable_total')->update([
            'payable_total' => DB::raw('grand_total'),
            'external_payment_due' => DB::raw('grand_total'),
        ]);

        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('payable_total', 10, 2)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['payable_total', 'gift_card_total', 'wallet_total', 'external_payment_due']);
        });
    }
};
