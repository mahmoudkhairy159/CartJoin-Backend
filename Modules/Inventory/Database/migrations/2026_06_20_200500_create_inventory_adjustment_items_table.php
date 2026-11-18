<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('adjustment_id');
            $table->unsignedBigInteger('variant_id');
            $table->integer('quantity_before')->default(0);
            $table->integer('quantity_change')->default(0);
            $table->integer('quantity_after')->default(0);

            $table->foreign('adjustment_id')->references('id')->on('inventory_adjustments')->onDelete('cascade');

            $table->index('adjustment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustment_items');
    }
};
