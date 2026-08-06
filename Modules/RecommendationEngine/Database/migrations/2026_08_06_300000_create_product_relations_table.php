<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;

/**
 * Creates the `product_relations` table.
 *
 * Holds product-to-product relations: nightly-computed (SIMILAR,
 * FREQUENTLY_BOUGHT) or tenant-curated (CURATED). `tenant_id` is always
 * resolved from context, never the request body (Principle I). Product refs
 * are soft (no FK) so a row survives a catalog deletion and is simply
 * filtered out at serve time by the eligibility checker.
 *
 * `type` is a tinyInteger backed by ProductRelationType enum
 * (1: SIMILAR, 2: FREQUENTLY_BOUGHT, 3: CURATED).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_relations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('related_product_id');

            $table
                ->unsignedTinyInteger('type')
                ->default(ProductRelationType::SIMILAR->value)
                ->comment('ProductRelationType enum: 1: SIMILAR, 2: FREQUENTLY_BOUGHT, 3: CURATED');

            $table->decimal('score', 8, 4)->default(0);

            // Placement applies to CURATED pins; nullable means "any placement".
            $table
                ->unsignedTinyInteger('placement')
                ->nullable()
                ->comment('RecommendationPlacement enum: 1: PRODUCT_PAGE, 2: CART_PAGE, 3: HOMEPAGE, 4: CHECKOUT_PAGE');

            $table->integer('sort_order')->default(0);

            $table->timestamps();

            // One edge per type per tenant.
            $table->unique(['tenant_id', 'product_id', 'related_product_id', 'type'], 'pr_tenant_product_type_unique');
            // Serving path: forProduct() by subject product.
            $table->index(['tenant_id', 'product_id', 'type']);
            // Nightly replacement + top-N slicing.
            $table->index(['tenant_id', 'type', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_relations');
    }
};
