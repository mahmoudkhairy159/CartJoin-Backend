<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * US1 — related products serving (content-similarity reads + curated pins).
 * Covers: primary-category score precedence, pin ahead of computed
 * candidates, and the anchor stale-revalidation property (consolidated in
 * RecommendationEligibilityTest; this test covers the ordering concerns).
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

    public function test_recommendation_prices_use_the_lowest_active_local_price_even_on_a_cache_hit(): void
    {
        $tenant = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);
        $candidate = $this->publishedProduct($tenant->id);
        $service = app(RecommendationServiceInterface::class);
        $service->pin($subject->id, $candidate->id, $tenant->id);
        self::assertSame('12.50', $service->forProduct($subject->id, $tenant->id)->sole()['price']);

        foreach (['later' => [2, '8.25', 1], 'inactive' => [0, '1.00', 0], 'free' => [0, '0.00', 1]] as $sku => [$sort, $price, $active]) {
            DB::table('product_variants')->insert([
                'tenant_id' => $tenant->id, 'product_id' => $candidate->id,
                'sku' => $sku, 'price' => $price, 'sort_order' => $sort, 'is_active' => $active,
            ]);
        }

        self::assertSame('8.25', $service->forProduct($subject->id, $tenant->id)->sole()['price']);
    }

    public function test_foreign_variant_cannot_price_a_local_recommendation_or_publish_a_subject(): void
    {
        $tenant = Tenant::factory()->create();
        $foreign = Tenant::factory()->create();
        $subject = $this->publishedProduct($tenant->id);
        $candidate = $this->publishedProduct($tenant->id);
        DB::table('product_variants')->insert([
            'tenant_id' => $foreign->id, 'product_id' => $candidate->id, 'sku' => 'foreign',
            'price' => '1.00', 'sort_order' => 0, 'is_active' => 1,
        ]);
        $service = app(RecommendationServiceInterface::class);
        $service->pin($subject->id, $candidate->id, $tenant->id);
        self::assertSame('12.50', $service->forProduct($subject->id, $tenant->id)->sole()['price']);

        DB::table('product_variants')->where('product_id', $candidate->id)
            ->where('tenant_id', $tenant->id)->update(['is_active' => 0]);
        self::assertFalse($service->isPublicProduct($candidate->id, $tenant->id));
    }

    public function test_rankings_keep_scope_and_rank_while_daily_metrics_aggregate_only_the_requested_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $first = $this->publishedProduct($tenant->id);
        $second = $this->publishedProduct($tenant->id);
        foreach ([[$second, 1, 0.3], [$first, 2, 0.9]] as [$product, $rank, $score]) {
            DB::table('recommendation_rankings')->insert([
                'tenant_id' => $tenant->id, 'product_id' => $product->id, 'scope_key' => null,
                'rail' => RecommendationRail::TRENDING->value, 'rank' => $rank, 'score' => $score, 'generated_at' => now(),
            ]);
        }
        foreach ([[$tenant, $first, 7], [$tenant, $second, 3], [$other, $first, 99]] as [$owner, $product, $views]) {
            DB::table('recommendation_metrics')->insert([
                'tenant_id' => $owner->id, 'product_id' => $product->id, 'rail' => RecommendationRail::TRENDING->value,
                'day' => today()->toDateString(), 'impressions' => $views, 'clicks' => 1,
            ]);
        }
        $service = app(RecommendationServiceInterface::class);
        self::assertSame([$second->id, $first->id], $service->trending($tenant->id)->pluck('id')->all());
        self::assertSame([], $service->bestsellersForCategory($tenant->id, 1)->all());
        $row = $service->performance($tenant->id, RecommendationRail::TRENDING)['rows']->sole();
        self::assertSame(10, (int) $row->impressions);
        self::assertSame(2, (int) $row->clicks);
        self::assertSame(today()->toDateString(), $row->day);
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
