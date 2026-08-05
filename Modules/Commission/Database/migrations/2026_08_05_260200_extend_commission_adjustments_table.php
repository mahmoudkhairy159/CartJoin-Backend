<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turns commission_adjustments into a real clawback ledger (data-model.md
 * Migration 3).
 *
 * Backs refund reversal idempotency with a database UNIQUE constraint
 * (REQ-057-014). Both columns are nullable, so manual adjustments
 * (both null) remain unconstrained — MySQL NULL-distinctness works *for* us.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_adjustments', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable()->after('vendor_id');
            $table->unsignedBigInteger('order_item_id')->nullable()->after('order_id');
            $table->unsignedBigInteger('refund_id')->nullable()->after('order_item_id');
            $table->unsignedBigInteger('order_item_commission_id')->nullable()->after('refund_id');

            $table->unsignedTinyInteger('type')->default(5)->after('order_item_commission_id');

            $table->unsignedBigInteger('currency_id')->after('type');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->json('metadata')->nullable()->after('currency_id');

            // Refund reversal idempotency — at most one adjustment per
            // (refund, order item) pair.
            $table->unique(['refund_id', 'order_item_id']);

            $table->index(['tenant_id', 'vendor_id', 'created_at']);
            $table->index(['order_item_commission_id']);
            $table->index(['order_item_id']);
        });
    }

    public function down(): void
    {
        Schema::table('commission_adjustments', function (Blueprint $table): void {
            $table->dropIndex(['order_item_id']);
            $table->dropIndex(['order_item_commission_id']);
            $table->dropIndex(['tenant_id', 'vendor_id', 'created_at']);
            $table->dropUnique(['refund_id', 'order_item_id']);

            $table->dropColumn('metadata');

            $table->dropForeign(['currency_id']);
            $table->dropColumn('currency_id');

            $table->dropColumn('type');
            $table->dropColumn('order_item_commission_id');
            $table->dropColumn('refund_id');
            $table->dropColumn('order_item_id');
            $table->dropColumn('order_id');
        });
    }
};
