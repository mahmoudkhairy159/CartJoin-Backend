<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('refund_id');
            $table->unsignedBigInteger('order_item_id');
            $table->integer('quantity');
            $table->decimal('amount', 12, 2);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->foreign('refund_id')->references('id')->on('refunds')->onDelete('cascade');
            // Financial ledger integrity: an OrderItem still referenced by a
            // RefundItem cannot be removed out from under it.
            $table->foreign('order_item_id', 'refund_items_order_item_fk')
                ->references('id')->on('order_items')
                ->restrictOnDelete();

            $table->index('refund_id');
            $table->index('order_item_id');
            $table->unique(['refund_id', 'order_item_id'], 'refund_items_refund_id_order_item_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_items');
    }
};
