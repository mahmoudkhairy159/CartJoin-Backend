<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('tenant_id');
            $table->string('sku')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->decimal('cost_price', 10, 2)->nullable();
            $table->decimal('weight', 10, 3)->nullable();
            $table->unsignedBigInteger('image_id')->references('id')->on('product_images')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->integer('sort_order')->default(1);
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Per-tenant SKU uniqueness (Constitution Principle I).
            $table->unique(['tenant_id', 'sku']);

            // Product-led publishability and price lookups, including the discovery price probe.
            $table->index(['product_id', 'tenant_id', 'is_active', 'price'], 'product_variants_scope_price_idx');
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
