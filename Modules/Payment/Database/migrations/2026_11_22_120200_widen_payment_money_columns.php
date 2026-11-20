<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 money precision: payment-side allocation and reconciliation money
 * columns move to DECIMAL(12,2). They were (10,2) while `payments.amount`
 * and `payment_intents.amount` are (12,2) — allocating a single intent
 * above 99,999,999.99 to its orders would have failed the insert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_intent_order_allocations', function (Blueprint $table): void {
            $table->decimal('external_amount', 12, 2)->change();
            $table->decimal('wallet_amount', 12, 2)->change();
            $table->decimal('gift_card_amount', 12, 2)->change();
        });

        Schema::table('payment_reconciliation_cases', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('payment_reconciliation_cases', function (Blueprint $table): void {
            $table->decimal('amount', 10, 2)->nullable()->change();
        });

        Schema::table('payment_intent_order_allocations', function (Blueprint $table): void {
            $table->decimal('external_amount', 10, 2)->change();
            $table->decimal('wallet_amount', 10, 2)->change();
            $table->decimal('gift_card_amount', 10, 2)->change();
        });
    }
};
