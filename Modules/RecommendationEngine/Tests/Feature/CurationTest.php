<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * US3 — tenant curation (pin/exclude) overrides computed scores, but pins
 * are themselves live-filtered (an unpublished pin is never served).
 *
 * Per project policy, tests are written but NOT executed without confirmation.
 */
final class CurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pin_appears_ahead_of_computed_candidate(): void
    {
        $tenant = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);
        $computed = $this->publishedProduct($tenant->id);
        $pinned = $this->publishedProduct($tenant->id);

        DB::table('product_relations')->insert([
            'tenant_id' => $tenant->id, 'product_id' => $subject->id, 'related_product_id' => $computed->id,
            'type' => ProductRelationType::SIMILAR->value, 'score' => 0.95, 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $service = app(RecommendationService::class);
        $service->pin($subject->id, $pinned->id, $tenant->id, RecommendationPlacement::PRODUCT_PAGE, 0);

        $ids = $service->forProduct($subject->id, $tenant->id, RecommendationPlacement::PRODUCT_PAGE)->pluck('id')->all();
        $this->assertSame($pinned->id, $ids[0]);
        $this->assertContains($computed->id, $ids);
    }

    public function test_exclude_then_remove_restores_visibility(): void
    {
        $tenant = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);
        $candidate = $this->publishedProduct($tenant->id);

        DB::table('product_relations')->insert([
            'tenant_id' => $tenant->id, 'product_id' => $subject->id, 'related_product_id' => $candidate->id,
            'type' => ProductRelationType::SIMILAR->value, 'score' => 0.9, 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $service = app(RecommendationService::class);
        $this->assertContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));

        $service->exclude($candidate->id, RecommendationExclusionScope::SIMILAR, $tenant->id);
        $this->assertNotContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));

        $service->removeExclusion($candidate->id, RecommendationExclusionScope::SIMILAR, $tenant->id);
        $this->assertContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));
    }

    public function test_unpublished_pinned_product_is_never_served(): void
    {
        $tenant = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);
        $pinned = $this->publishedProduct($tenant->id);

        $service = app(RecommendationService::class);
        $service->pin($subject->id, $pinned->id, $tenant->id, null, 0);
        $this->assertContains($pinned->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));

        // Pin exists but the product is now unpublished → filtered out.
        $pinned->update(['status' => ProductStatus::INACTIVE, 'published_at' => null]);
        $this->assertNotContains($pinned->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));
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
            'product_id' => $product->id, 'tenant_id' => $tenantId,
            'sku' => 'cur-'.$product->id, 'price' => 10.00, 'is_active' => 1, 'sort_order' => 1,
        ]);

        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($tenantId);
        $inventory->getOrCreateBalance($variantId, (int) $location->id, $tenantId)->update(['on_hand' => 5]);

        return $product->fresh();
    }
}
