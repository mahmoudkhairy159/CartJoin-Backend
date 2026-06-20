<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_lines', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('settlement_id');
            $table->foreign('settlement_id')->references('id')->on('settlements')->onDelete('cascade');

            // Polymorphic source (order_item_commission, refund, adjustment, payout_fee, etc.)
            $table->nullableMorphs('source');

            $table->decimal('amount', 12, 2)->default(0);
            $table->string('description')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'settlement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_lines');
    }
};
