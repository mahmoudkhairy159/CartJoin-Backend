<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Jobs\RecordRecommendationImpressionJob;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-070-009 — public vs auth access matrix.
 *
 * Browse rails (related/fbt/trending/recently-viewed/track-view/track) are
 * public; `personalized` requires auth:user-api. Tenant context is supplied
 * via X-Tenant-ID.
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

    public function test_recommendation_filters_keep_visibility_and_auth_ahead_of_query_validation(): void
    {
        $tenant = Tenant::factory()->create();
        $own = $this->publishedProduct($tenant->id);
        $foreign = $this->publishedProduct(Tenant::factory()->create()->id);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $base = '/api/user/v1/';
        $this->getJson($base.'recommendations/personalized?limit[]=1')->assertUnauthorized();
        foreach (['related', 'frequently-bought-together'] as $suffix) {
            $this->getJson($base.'products/not-a-number/'.$suffix)->assertNotFound();
            $this->getJson($base.'products/not-a-number/'.$suffix.'?limit=0')->assertNotFound();
            $this->getJson($base.'products/'.$foreign->id.'/'.$suffix.'?limit=0')->assertNotFound();
            $this->getJson($base.'products/'.$own->id.'/'.$suffix.'?limit=0')
                ->assertUnprocessable()->assertJsonValidationErrors('limit');
        }
        $this->getJson($base.'products/'.$own->id.'/related?placement=999')
            ->assertUnprocessable()->assertJsonValidationErrors('placement');
        $this->getJson($base.'products/'.$own->id.'/related?placement=1&limit=99')->assertOk();
        foreach (['trending', 'recently-viewed'] as $rail) {
            $this->getJson($base.'recommendations/'.$rail.'?limit[]=1')->assertUnprocessable()
                ->assertJsonValidationErrors('limit');
        }
    }

    public function test_tenant_recommendation_queries_validate_pages_and_performance_filters(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $this->actingAs(TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]), 'tenant-api');
        $base = '/api/tenant/v1/recommendations/';
        foreach (['pins', 'exclusions'] as $list) {
            $this->getJson($base.$list.'?page=0&perPage[]=1')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
            $this->getJson($base.$list.'?perPage=101')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        }
        $this->getJson($base.'performance?rail=99&days=-1')->assertUnprocessable()->assertJsonValidationErrors(['rail', 'days']);
        $this->getJson($base.'performance?rail=5&days=7')->assertOk()->assertJsonPath('data.days', 7)->assertJsonPath('data.rail', 5);
        $this->getJson($base.'performance')->assertOk()->assertJsonPath('data.days', 30);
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

    public function test_tracking_resolves_rail_aliases_and_never_dispatches_a_foreign_product(): void
    {
        Queue::fake([RecordRecommendationImpressionJob::class]);
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $own = $this->publishedProduct($tenant->id);
        $foreign = $this->publishedProduct($other->id);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $ownUrl = '/api/user/v1/recommendations/'.$own->id.'/track';
        $this->postJson($ownUrl, ['event' => 'open', 'rail' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['event', 'rail'])
            ->assertJsonPath('statusCode', 422)->assertJsonPath('success', false);
        $this->postJson('/api/user/v1/recommendations/'.$foreign->id.'/track', ['tenant_id' => $other->id])
            ->assertAccepted();
        Queue::assertNotPushed(RecordRecommendationImpressionJob::class);

        foreach ([
            [[], RecommendationRail::RELATED, 'impression'],
            [['rail' => 'fbt', 'event' => 'click'], RecommendationRail::FREQUENTLY_BOUGHT, 'click'],
            [['rail' => (string) RecommendationRail::TRENDING->value], RecommendationRail::TRENDING, 'impression'],
        ] as [$body, $rail, $event]) {
            $this->postJson($ownUrl, $body)->assertAccepted();
            Queue::assertPushed(RecordRecommendationImpressionJob::class, fn ($job) => $job->productId === $own->id
                && $job->tenantId === $tenant->id && $job->rail === $rail && $job->event === $event);
        }
        Queue::assertPushedTimes(RecordRecommendationImpressionJob::class, 3);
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
