<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 money precision: the order tender-breakdown totals move from
 * DECIMAL(10,2) to the DECIMAL(12,2) house standard used by every other
 * order money column (grand_total, subtotal, ...). The four tender columns
 * plus loyalty_discount_total must scale with grand_total or an invoice
 * above 99,999,999.99 fails the tender insert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('payable_total', 12, 2)->change();
            $table->decimal('gift_card_total', 12, 2)->default(0)->change();
            $table->decimal('wallet_total', 12, 2)->default(0)->change();
            $table->decimal('external_payment_due', 12, 2)->default(0)->change();
            $table->decimal('loyalty_discount_total', 12, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('payable_total', 10, 2)->change();
            $table->decimal('gift_card_total', 10, 2)->default(0)->change();
            $table->decimal('wallet_total', 10, 2)->default(0)->change();
            $table->decimal('external_payment_due', 10, 2)->default(0)->change();
            $table->decimal('loyalty_discount_total', 10, 2)->nullable()->change();
        });
    }
};
