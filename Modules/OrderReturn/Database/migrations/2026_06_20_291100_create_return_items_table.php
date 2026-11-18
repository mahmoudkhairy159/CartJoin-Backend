<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('return_request_id');
            $table->foreign('return_request_id')->references('id')->on('return_requests')->onDelete('cascade');

            // Soft references — snapshots must survive order/variant edits
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('variant_id')->nullable();

            $table->unsignedInteger('quantity_requested')->default(0);
            $table->unsignedInteger('quantity_received')->default(0);

            // ReturnItemCondition backed enum (tinyint 1-4).
            $table->unsignedTinyInteger('condition')->default(1);
            $table->unsignedTinyInteger('restock')->default(1);

            // Inspection result. `vendor_recommendation` is a
            // VendorReturnRecommendation backed enum (tinyint 1-2) and is
            // advisory only — it never moves the parent request's status.
            $table->unsignedTinyInteger('vendor_recommendation')->nullable();
            $table->text('inspection_notes')->nullable();
            $table->timestamp('inspected_at')->nullable();

            // Per-line restock stamp — what makes restock() idempotent.
            $table->timestamp('restocked_at')->nullable();

            $table->timestamps();

            // One return may not name the same order line twice; the same
            // class of double-counting bug Refund guards against in code is
            // simply impossible here.
            $table->unique(['return_request_id', 'order_item_id']);
            $table->index('return_request_id');
            $table->index('order_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
    }
};
