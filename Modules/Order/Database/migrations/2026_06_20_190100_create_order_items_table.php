<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('order_id');
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Soft references — no FK constraint; snapshot survives product deletion
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();

            // AUTH-001 — immutable vendor-ownership snapshot captured at order
            // placement; do not derive ownership from the current, mutable
            // product row.
            $table->unsignedBigInteger('vendor_id')->nullable();

            // Immutable snapshots captured at order placement
            $table->string('product_name');
            $table->string('variant_name')->nullable();
            $table->string('sku')->nullable();
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('unit_discount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);

            $table->integer('quantity')->default(1);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->integer('refunded_qty')->default(0);

            $table->string('image_url')->nullable();

            $table->timestamps();

            $table->index('order_id');
            $table->index(['tenant_id', 'variant_id']);
            $table->index(['tenant_id', 'vendor_id'], 'order_items_tenant_vendor_idx');
            $table->index(['product_id', 'order_id'], 'order_items_product_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
