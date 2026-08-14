<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DATA-002 — refunds.payment_id/order_id and refund_items.order_item_id
 * were raw unsignedBigInteger columns with no database-enforced
 * referential integrity. Financial ledger rows must not silently orphan:
 * restrictOnDelete() blocks removing a Payment/Order/OrderItem still
 * referenced by a Refund, rather than allowing the reference to vanish.
 *
 * payment_id stays nullable (a refund can exist before a leg's payment
 * association is fully resolved in edge cases already tolerated by the
 * schema); the FK still enforces integrity for any non-null value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->foreign('payment_id', 'refunds_payment_fk')
                ->references('id')->on('payments')
                ->restrictOnDelete();

            $table->foreign('order_id', 'refunds_order_fk')
                ->references('id')->on('orders')
                ->restrictOnDelete();
        });

        Schema::table('refund_items', function (Blueprint $table): void {
            $table->foreign('order_item_id', 'refund_items_order_item_fk')
                ->references('id')->on('order_items')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('refund_items', function (Blueprint $table): void {
            $table->dropForeign('refund_items_order_item_fk');
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropForeign('refunds_payment_fk');
            $table->dropForeign('refunds_order_fk');
        });
    }
};
