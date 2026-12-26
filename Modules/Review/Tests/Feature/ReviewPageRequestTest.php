<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class ReviewPageRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_questions_require_a_visible_store_product_before_validating_the_page(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id, 'status' => ProductStatus::ACTIVE, 'published_at' => now()->subMinute(),
        ]);
        ProductVariant::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => $product->id, 'price' => '10.00', 'is_active' => 1,
        ]);
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        foreach ([ProductQuestionStatus::PUBLISHED, ProductQuestionStatus::PENDING] as $status) {
            ProductQuestion::create([
                'user_id' => $buyer->id, 'tenant_id' => $tenant->id, 'product_id' => $product->id,
                'question' => $status->name, 'status' => $status,
            ]);
        }
        $url = "/api/user/v1/products/{$product->id}/questions";
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson($url.'?perPage=1')->assertOk()->assertJsonPath('data.data.0.question', 'PUBLISHED')
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.pagination.per_page', 1);
        $this->getJson($url.'?page=0&per_page[]=1')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson('/api/user/v1/products/999999/questions?page=0')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $other->id);
        $this->getJson($url.'?tenant_id='.$tenant->id)->assertNotFound();
        $this->getJson($url.'?page=0')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $product->update(['published_at' => null]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_my_reviews_and_eligible_orders_validate_paging_only_after_authentication(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $buyer->tenantCustomers()->firstOrCreate(['tenant_id' => $tenant->id]);
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson('/api/user/v1/me/reviews?page=0')->assertUnauthorized();
        $this->actingAs($buyer, 'user-api');
        foreach (['/api/user/v1/me/reviews', '/api/user/v1/me/reviews/eligible-items'] as $path) {
            $this->getJson($path.'?page=-1&per_page=bad')->assertUnprocessable()
                ->assertJsonValidationErrors(['page', 'per_page']);
        }
    }

    public function test_tenant_pages_validate_reminder_history_and_report_filters(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson('/api/tenant/v1/review-reminders?page[]=2&per_page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'per_page']);
        foreach (['review_id', 'reviewId'] as $key) {
            $this->getJson('/api/tenant/v1/review-reports?'.$key.'[]=1')->assertUnprocessable();
        }
    }
}
