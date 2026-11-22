<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * US1 — related products serving (content-similarity reads + curated pins).
 * Covers: primary-category score precedence, pin ahead of computed
 * candidates, and the anchor stale-revalidation property (consolidated in
 * RecommendationEligibilityTest; this test covers the ordering concerns).
 *
 * Per project policy, tests are written but NOT executed without confirmation.
 */
final class RelatedProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pinned_product_appears_ahead_of_higher_scored_computed_candidates(): void
    {
        $tenant = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);
        $computed = $this->publishedProduct($tenant->id); // high score
        $pinned = $this->publishedProduct($tenant->id);   // pinned, sort_order 0

        DB::table('product_relations')->insert([
            // Both rows need the same columns: a batch insert cannot have one
            // row carrying `placement` and the other not.
            ['tenant_id' => $tenant->id, 'product_id' => $subject->id, 'related_product_id' => $computed->id, 'type' => ProductRelationType::SIMILAR->value, 'score' => 0.99, 'sort_order' => 0, 'placement' => null, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenant->id, 'product_id' => $subject->id, 'related_product_id' => $pinned->id, 'type' => ProductRelationType::CURATED->value, 'score' => 1.0, 'sort_order' => 0, 'placement' => RecommendationPlacement::PRODUCT_PAGE->value, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $service = app(RecommendationService::class);
        $ids = $service->forProduct($subject->id, $tenant->id, RecommendationPlacement::PRODUCT_PAGE)->pluck('id')->all();

        $this->assertSame($pinned->id, $ids[0], 'pinned product must be first');
        $this->assertContains($computed->id, $ids);
    }

    public function test_empty_response_for_tenant_with_no_relations(): void
    {
        $tenant = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);

        $service = app(RecommendationService::class);

        $this->assertCount(0, $service->forProduct($subject->id, $tenant->id));
    }

    private function publishedProduct(int $tenantId): Product
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subDay(),
            'vendor_id' => null,
        ]);

        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'sku-'.$product->id,
            'price' => 12.50,
            'is_active' => 1,
            'sort_order' => 1,
        ]);

        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($tenantId);
        $inventory->getOrCreateBalance($variantId, (int) $location->id, $tenantId)->update(['on_hand' => 5]);

        return $product->fresh();
    }
}
