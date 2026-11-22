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
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-070-001 — the anchor correctness property of the whole module:
 * a served recommendation must NEVER include a product that is currently
 * unpublished, out-of-stock (non-backorder), or vendor-unapproved, even when
 * a stale precomputed row says otherwise.
 *
 * This test is the consolidated eligibility suite across rails. Per project
 * policy, tests are written but NOT executed without explicit confirmation.
 */
final class RecommendationEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpublished_product_is_filtered_even_with_a_precomputed_row(): void
    {
        [$tenant, $subject, $candidate] = $this->tenantWithTwoPublishedProducts();

        // Precomputed SIMILAR row exists.
        DB::table('product_relations')->insert([
            'tenant_id' => $tenant->id,
            'product_id' => $subject->id,
            'related_product_id' => $candidate->id,
            'type' => ProductRelationType::SIMILAR->value,
            'score' => 0.9,
            'sort_order' => 0,
        ]);

        // Candidate is recommendable while published.
        $service = app(RecommendationService::class);
        $this->assertContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));

        // Now unpublish the candidate — it must disappear from the served rail
        // even though its precomputed row still exists.
        $candidate->update(['status' => ProductStatus::INACTIVE, 'published_at' => null]);

        $this->assertNotContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));
    }

    public function test_excluded_product_is_filtered_for_its_scope_only(): void
    {
        [$tenant, $subject, $candidate] = $this->tenantWithTwoPublishedProducts();

        DB::table('product_relations')->insert([
            'tenant_id' => $tenant->id,
            'product_id' => $subject->id,
            'related_product_id' => $candidate->id,
            'type' => ProductRelationType::SIMILAR->value,
            'score' => 0.9,
            'sort_order' => 0,
        ]);
        DB::table('recommendation_rankings')->insert([
            'tenant_id' => $tenant->id,
            'rail' => RecommendationRail::TRENDING->value,
            'scope_key' => null,
            'product_id' => $candidate->id,
            'score' => 5,
            'rank' => 1,
            'generated_at' => now(),
        ]);

        $service = app(RecommendationService::class);

        // Exclude from SIMILAR only.
        $service->exclude($candidate->id, RecommendationExclusionScope::SIMILAR, $tenant->id);

        // Removed from related (SIMILAR) rail.
        $this->assertNotContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));
        // Still present in trending (only SIMILAR was excluded).
        $this->assertContains($candidate->id, $service->trending($tenant->id)->pluck('id'));

        // Excluding via ALL removes it from every rail.
        $service->exclude($candidate->id, RecommendationExclusionScope::ALL, $tenant->id);
        $this->assertNotContains($candidate->id, $service->trending($tenant->id)->pluck('id'));
    }

    public function test_scope_all_exclusion_overrides_everything(): void
    {
        [$tenant, $subject, $candidate] = $this->tenantWithTwoPublishedProducts();

        DB::table('product_relations')->insert([
            'tenant_id' => $tenant->id,
            'product_id' => $subject->id,
            'related_product_id' => $candidate->id,
            'type' => ProductRelationType::SIMILAR->value,
            'score' => 0.9,
            'sort_order' => 0,
        ]);

        $service = app(RecommendationService::class);
        $service->exclude($candidate->id, RecommendationExclusionScope::ALL, $tenant->id);

        $this->assertNotContains($candidate->id, $service->forProduct($subject->id, $tenant->id)->pluck('id'));
    }

    /**
     * @return array{0: Tenant, 1: Product, 2: Product}
     */
    private function tenantWithTwoPublishedProducts(): array
    {
        $tenant = Tenant::factory()->create();

        $subject = $this->publishedProduct($tenant->id);
        $candidate = $this->publishedProduct($tenant->id);

        return [$tenant, $subject, $candidate];
    }

    private function publishedProduct(int $tenantId): Product
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subDay(),
            'vendor_id' => null,
        ]);

        // publishability requires at least one active variant with price > 0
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
