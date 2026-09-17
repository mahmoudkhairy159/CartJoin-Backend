<?php

declare(strict_types=1);

namespace Database\Seeders\VendorShowcase;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;
use Modules\RecommendationEngine\App\Models\RecommendationMetric;
use Modules\RecommendationEngine\App\Models\RecommendationRanking;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

/**
 * `RecommendationEngineSeeder` only ever populates `product_relations`
 * (curated pairs) — `recommendation_exclusions`, `recommendation_rankings`,
 * and `recommendation_metrics` are always empty everywhere. This seeder
 * fills all three, scoped to the showcase catalog:
 * - a BESTSELLER ranking for the showcase speaker within its own category
 *   (the cold-start fallback list `recommendation_rankings` exists for);
 * - a day's RELATED-rail impression/click rollup for the same product;
 * - an FBT-scope exclusion for the desk organizer (a realistic merchandising
 *   rule: a low-margin accessory the vendor doesn't want cross-sold next to
 *   higher-ticket items, so it's opted out of the "frequently bought
 *   together" rail specifically, while still eligible everywhere else).
 */
class ShowcaseRecommendationSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', ShowcaseCatalogSeeder::TENANT_CODE)->first();
        $vendor = Vendor::withoutGlobalScopes()->where('slug', ShowcaseCatalogSeeder::VENDOR_SLUG)->first();

        if (! $tenant || ! $vendor) {
            $this->command?->warn('ShowcaseRecommendationSeeder: anchor tenant/vendor not found.');

            return;
        }

        $products = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('vendor_id', $vendor->id)
            ->where('sku', 'like', ShowcaseCatalogSeeder::SKU_PREFIX.'%')
            ->orderBy('id')
            ->get(['id', 'sku']);

        if ($products->isEmpty()) {
            $this->command?->warn('ShowcaseRecommendationSeeder: run ShowcaseCatalogSeeder first.');

            return;
        }

        $speaker = $products->firstWhere('sku', ShowcaseCatalogSeeder::SKU_PREFIX.'BT-SPEAKER') ?? $products->first();
        $deskOrganizer = $products->firstWhere('sku', ShowcaseCatalogSeeder::SKU_PREFIX.'DESK-ORGANIZER') ?? $products->last();

        $speakerModel = Product::withoutGlobalScopes()->find($speaker->id);
        $categoryId = $speakerModel?->categories()->value('categories.id');

        $ranking = RecommendationRanking::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'rail' => RecommendationRail::BESTSELLER->value,
                'scope_key' => $categoryId !== null ? (string) $categoryId : null,
                'product_id' => $speaker->id,
            ],
            [
                'score' => '98.5000',
                'rank' => 1,
                'generated_at' => Carbon::now(),
            ]
        );

        $today = Carbon::today();
        $metric = RecommendationMetric::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'rail' => RecommendationRail::RELATED->value,
                'product_id' => $speaker->id,
                'day' => $today,
            ],
            [
                'impressions' => 420,
                'clicks' => 37,
            ]
        );

        $exclusion = RecommendationExclusion::withoutGlobalScopes()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'product_id' => $deskOrganizer->id,
                'scope' => RecommendationExclusionScope::FBT->value,
            ],
        );

        $this->seedStatistics('ShowcaseRecommendationSeeder', [
            'Tenant' => $tenant->code,
            'Vendor' => $vendor->slug,
            'Ranking id (BESTSELLER)' => $ranking->id,
            'Metric id (RELATED, '.$today->toDateString().')' => $metric->id,
            'Exclusion id (FBT)' => $exclusion->id,
        ]);
    }
}
