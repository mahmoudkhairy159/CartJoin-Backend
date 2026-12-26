<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Services\RecommendationService;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * US2 — recently viewed (Redis, guest-aware). Covers dedupe and
 * tenant/session namespacing (no cross-tenant signal leakage).
 *
 * Requires a Redis backend — the array cache store does not serve the Redis
 * list primitives the service uses. CI supplies an isolated Redis process.
 */
final class RecentlyViewedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * This rail is the one place the service talks to Redis directly — list
     * primitives (LPUSH/LREM/LTRIM) the array store cannot stand in for. With
     * no phpredis extension the whole case is meaningless rather than
     * failing, so it is skipped; everywhere Redis exists it runs.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('redis')) {
            $this->markTestSkipped('The recently-viewed rail needs the phpredis extension.');
        }
    }

    public function test_repeated_views_do_not_duplicate_and_guest_sessions_are_separate(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->publishedProduct($tenant->id);
        $service = app(RecommendationService::class);
        $session = (string) Str::uuid();

        try {
            $service->recordView($product->id, $tenant->id, null, $session);
            $service->recordView($product->id, $tenant->id, null, $session);
            $aIds = $service->recentlyViewed($tenant->id, null, $session)->pluck('id');
            $this->assertSame([$product->id], $aIds->all(), 'duplicate view must not duplicate the entry');
            $this->assertCount(0, $service->recentlyViewed($tenant->id, null, (string) Str::uuid()));
        } finally {
            Redis::del("tenant:{$tenant->id}:guest:{$session}:recently_viewed");
        }
    }

    public function test_keys_are_namespaced_per_tenant(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $productA = $this->publishedProduct($tenantA->id);
        $service = app(RecommendationService::class);

        $session = (string) Str::uuid();
        try {
            $service->recordView($productA->id, $tenantA->id, null, $session);
            $this->assertSame([$productA->id], $service->recentlyViewed($tenantA->id, null, $session)->pluck('id')->all());
            $this->assertCount(0, $service->recentlyViewed($tenantB->id, null, $session));
        } finally {
            Redis::del("tenant:{$tenantA->id}:guest:{$session}:recently_viewed");
        }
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
            'sku' => 'rv-'.$product->id,
            'price' => 9.99,
            'is_active' => 1,
            'sort_order' => 1,
        ]);

        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($tenantId);
        $inventory->getOrCreateBalance($variantId, (int) $location->id, $tenantId)->update(['on_hand' => 5]);

        return $product->fresh();
    }
}
