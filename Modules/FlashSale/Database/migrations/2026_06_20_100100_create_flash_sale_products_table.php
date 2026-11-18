<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sale_products', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('flash_sale_id');
            $table->foreign('flash_sale_id')->references('id')->on('flash_sales')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('variant_id');
            $table->decimal('sale_price', 10, 2);
            $table->integer('stock_limit')->nullable();
            $table->integer('sold_count')->default(0);
            $table->unsignedTinyInteger('is_active')->default(1);

            $table->unique(['flash_sale_id', 'variant_id']);
            $table->index(['tenant_id', 'flash_sale_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_products');
    }
};
