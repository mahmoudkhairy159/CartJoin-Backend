<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

/**
 * Creates the `recommendation_rankings` table.
 *
 * Tenant-global ordered lists that are NOT product→product: TRENDING
 * (global per tenant, scope_key null) and BESTSELLER (per category,
 * scope_key = the category id, used for cold-start fallback). One row per
 * (rail, scope_key, product). Replaced wholesale per (tenant, rail,
 * scope_key) on each producing nightly job run.
 *
 * `rail` is a tinyInteger backed by RecommendationRail enum
 * (5: TRENDING, 6: BESTSELLER). Only the global-list rails are stored here;
 * product-anchored rails live in `product_relations`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_rankings', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table
                ->unsignedTinyInteger('rail')
                ->comment('RecommendationRail enum: 5: TRENDING, 6: BESTSELLER');

            // For BESTSELLER: the category id. Null for TRENDING (tenant-global).
            $table->string('scope_key', 64)->nullable();

            $table->unsignedBigInteger('product_id');

            $table->decimal('score', 10, 4)->default(0);
            $table->unsignedInteger('rank')->default(1);
            $table->timestamp('generated_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'rail', 'scope_key', 'product_id'], 'rr_tenant_rail_scope_product_unique');
            $table->index(['tenant_id', 'rail', 'scope_key', 'rank']);
            $table->index(['tenant_id', 'rail', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_rankings');
    }
};
