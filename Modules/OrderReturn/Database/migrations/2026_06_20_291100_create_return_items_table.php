<?php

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

            $table->enum('condition', ['new', 'good', 'damaged', 'unusable'])->default('new');
            $table->unsignedTinyInteger('restock')->default(1);

            $table->timestamps();

            $table->index('return_request_id');
            $table->index('order_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
    }
};
