<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-070-009 — public vs auth access matrix.
 *
 * Browse rails (related/fbt/trending/recently-viewed/track-view/track) are
 * public; `personalized` requires auth:user-api. Tenant context is supplied
 * via X-Tenant-ID.
 *
 * Per project policy, tests are written but NOT executed without confirmation.
 */
final class PublicAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_reach_public_browse_rails(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->publishedProduct($tenant->id);

        $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/user/v1/products/'.$product->id.'/related')
            ->assertOk();

        $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/user/v1/recommendations/trending')
            ->assertOk();
    }

    public function test_personalized_requires_authentication(): void
    {
        $tenant = Tenant::factory()->create();

        $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/user/v1/recommendations/personalized')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_reach_personalized(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->actingAs($user, 'user-api')
            ->getJson('/api/user/v1/recommendations/personalized')
            ->assertOk();
    }

    public function test_track_beacon_returns_accepted(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->publishedProduct($tenant->id);

        $this->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->withHeader('X-Session-Id', 'sess-1')
            ->postJson('/api/user/v1/products/'.$product->id.'/track-view')
            ->assertAccepted();
    }

    private function publishedProduct(int $tenantId): Product
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subDay(),
            'vendor_id' => null,
        ]);

        DB::table('product_variants')->insert([
            'product_id' => $product->id, 'tenant_id' => $tenantId,
            'sku' => 'pa-'.$product->id, 'price' => 1.00, 'is_active' => 1, 'sort_order' => 1,
        ]);

        return $product->fresh();
    }
}
