<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 money precision: refund shipping and refund reconciliation case
 * amounts move to the DECIMAL(12,2) house standard. They were DECIMAL(10,2)
 * while `refunds.amount` and every other finance column is (12,2) — an
 * order above 99,999,999.99 would have failed the insert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->decimal('shipping_amount', 12, 2)->default(0)->change();
        });

        Schema::table('refund_reconciliation_cases', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('refund_reconciliation_cases', function (Blueprint $table): void {
            $table->decimal('amount', 10, 2)->nullable()->change();
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->decimal('shipping_amount', 10, 2)->default(0)->change();
        });
    }
};
