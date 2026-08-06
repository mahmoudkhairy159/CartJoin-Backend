<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;

/**
 * Creates the `recommendation_exclusions` table.
 *
 * Tenant-curated opt-outs. `scope = ALL` removes the product from every rail;
 * the other scopes (SIMILAR/FBT/PERSONALIZED/TRENDING) remove it only from
 * that rail. `tenant_id` is resolved from context, never the request body.
 *
 * `scope` is a tinyInteger backed by RecommendationExclusionScope enum
 * (1: ALL, 2: SIMILAR, 3: FBT, 4: PERSONALIZED, 5: TRENDING).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_exclusions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('product_id');

            $table
                ->unsignedTinyInteger('scope')
                ->default(RecommendationExclusionScope::ALL->value)
                ->comment('RecommendationExclusionScope enum: 1: ALL, 2: SIMILAR, 3: FBT, 4: PERSONALIZED, 5: TRENDING');

            $table->timestamps();

            $table->unique(['tenant_id', 'product_id', 'scope'], 're_tenant_product_scope_unique');
            $table->index(['tenant_id', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_exclusions');
    }
};
