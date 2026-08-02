<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class CartControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'CCTL_T',
            'email' => 'cctl-tenant@example.test',
            'phone' => '+8910000001',
            'is_active' => 1,
        ]);

        $this->user = User::create([
            'name' => 'Test Buyer',
            'email' => 'cctl.buyer@example.test',
            'phone' => '+8910000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);

        // Seed a currency row so getOrCreateForUser() does not throw.
        Currency::create([
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
            'exchange_rate' => '1.00',
            'is_active' => 1,
        ]);
    }

    // ---------------------------------------------------------------
    // 401 — unauthenticated access on all seven routes
    // ---------------------------------------------------------------

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/user/v1/cart')
            ->assertUnauthorized();
    }

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/cart/items', ['variant_id' => 999])
            ->assertUnauthorized();
    }

    public function test_update_requires_authentication(): void
    {
        $this->putJson('/api/user/v1/cart/items/999', ['quantity' => 2])
            ->assertUnauthorized();
    }

    public function test_destroy_requires_authentication(): void
    {
        $this->deleteJson('/api/user/v1/cart/items/999')
            ->assertUnauthorized();
    }

    public function test_apply_coupon_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/cart/coupon', ['code' => 'SAVE10'])
            ->assertUnauthorized();
    }

    public function test_remove_coupon_requires_authentication(): void
    {
        $this->deleteJson('/api/user/v1/cart/coupon')
            ->assertUnauthorized();
    }

    public function test_shipping_estimate_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/cart/shipping-estimate', ['address' => []])
            ->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // 422 — tenant context missing on store, applyCoupon, removeCoupon,
    //        shippingEstimate (REQ-045-001 regression — previously raw 500)
    // ---------------------------------------------------------------

    public function test_store_returns_422_when_tenant_header_missing(): void
    {
        $response = $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => 999,
            ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_apply_coupon_returns_422_when_tenant_header_missing(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/coupon', ['code' => 'SAVE10'])
            ->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_remove_coupon_returns_422_when_tenant_header_missing(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->deleteJson('/api/user/v1/cart/coupon')
            ->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_shipping_estimate_returns_422_when_tenant_header_missing(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/shipping-estimate', ['address' => []])
            ->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    // ---------------------------------------------------------------
    // 422 — validation on missing / non-existent variant_id, quantity < 1
    // ---------------------------------------------------------------

    public function test_store_validates_variant_id_required(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('variant_id');
    }

    public function test_store_validates_variant_id_exists(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => 999999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('variant_id');
    }

    public function test_store_validates_quantity_minimum(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('quantity');
    }

    // ---------------------------------------------------------------
    // 200 on index with valid tenant header
    // ---------------------------------------------------------------

    public function test_index_returns_200_with_valid_tenant(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->getJson('/api/user/v1/cart')
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'statusCode', 'data']);
    }

    // ---------------------------------------------------------------
    // 404 — update / destroy for item not in the buyer's cart
    // ---------------------------------------------------------------

    public function test_update_returns_404_for_item_not_in_cart(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->putJson('/api/user/v1/cart/items/999', ['quantity' => 2])
            ->assertStatus(404)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_destroy_returns_404_for_item_not_in_cart(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->deleteJson('/api/user/v1/cart/items/999')
            ->assertStatus(404)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function createActiveVariant(int $tenantId): ProductVariant
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'ctest-prod-'.uniqid(),
            'slug' => 'ctest-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        DB::table('product_translations')->insert([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => 'Cart Test Product '.uniqid(),
            'slug' => 'cart-test-product-'.uniqid(),
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'ctest-variant-'.uniqid(),
            'price' => '19.99',
            'is_active' => true,
        ]);
    }
}
