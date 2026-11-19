<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sale_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('flash_sale_product_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('discount_amount', 10, 2);
            $table->unsignedTinyInteger('status');
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'order_item_id'], 'flash_allocation_item_unique');
            $table->index(['tenant_id', 'order_id'], 'flash_allocation_order');
            $table->index(['tenant_id', 'flash_sale_product_id', 'status', 'user_id'], 'flash_allocation_capacity');
            $table->index(['tenant_id', 'status', 'expires_at'], 'flash_allocation_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_allocations');
    }
};
