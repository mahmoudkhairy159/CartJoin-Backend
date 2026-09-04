<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Models\ProductRelation;
use Modules\Tenant\App\Models\Tenant;

/**
 * Curated "frequently bought together" pairs for the first products per tenant.
 */
class RecommendationEngineSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->limit(5)->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('RecommendationEngineSeeder: no tenants.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $products = Product::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->limit(4)
                ->pluck('id');

            if ($products->count() < 2) {
                continue;
            }

            $pairs = [
                [$products[0], $products[1]],
                [$products[0], $products[min(2, $products->count() - 1)]],
            ];

            foreach ($pairs as $sort => [$productId, $relatedId]) {
                if ((int) $productId === (int) $relatedId) {
                    continue;
                }

                $row = ProductRelation::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'product_id' => $productId,
                        'related_product_id' => $relatedId,
                        'type' => ProductRelationType::CURATED->value,
                        'placement' => RecommendationPlacement::PRODUCT_PAGE->value,
                    ],
                    [
                        'score' => '0.9200',
                        'sort_order' => $sort + 1,
                    ]
                );

                if ($row->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->seedStatistics('RecommendationEngineSeeder', [
            'Relations created' => $created,
        ]);
    }
}
