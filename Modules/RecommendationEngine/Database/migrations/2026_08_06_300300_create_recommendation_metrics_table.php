<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

/**
 * Creates the `recommendation_metrics` table.
 *
 * Daily impression/click rollup powering the tenant performance endpoint.
 * Written ONLY by the queued RecordRecommendationImpressionJob — never
 * synchronously in the serve path (REQ-070-010). Single-row upsert per
 * (tenant, rail, product_id, day) from each beacon.
 *
 * `rail` is a tinyInteger backed by RecommendationRail enum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_metrics', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table
                ->unsignedTinyInteger('rail')
                ->comment('RecommendationRail enum: 1: RELATED, 2: FREQUENTLY_BOUGHT, 3: RECENTLY_VIEWED, 4: PERSONALIZED, 5: TRENDING, 6: BESTSELLER');

            $table->unsignedBigInteger('product_id');
            $table->date('day');

            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'rail', 'product_id', 'day'], 'rm_tenant_rail_product_day_unique');
            $table->index(['tenant_id', 'rail', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_metrics');
    }
};
