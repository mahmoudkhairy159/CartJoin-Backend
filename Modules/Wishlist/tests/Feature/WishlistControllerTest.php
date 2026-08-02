<?php

declare(strict_types=1);

namespace Modules\Wishlist\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;
use Tests\TestCase;

class WishlistControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'WCTL_T',
            'email' => 'wctl-tenant@example.test',
            'phone' => '+8910000001',
            'is_active' => 1,
        ]);

        $this->user = User::create([
            'name' => 'Test Buyer',
            'email' => 'wctl.buyer@example.test',
            'phone' => '+8910000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);
    }

    // ---------------------------------------------------------------
    // 401 — unauthenticated access on all four routes
    // ---------------------------------------------------------------

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/user/v1/wishlist/')
            ->assertUnauthorized();
    }

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/wishlist/items', ['variant_id' => 999])
            ->assertUnauthorized();
    }

    public function test_destroy_requires_authentication(): void
    {
        $this->deleteJson('/api/user/v1/wishlist/items/999')
            ->assertUnauthorized();
    }

    public function test_move_to_cart_requires_authentication(): void
    {
        $this->postJson('/api/user/v1/wishlist/items/999/move-to-cart')
            ->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // 422 — tenant context missing on store, destroy, moveToCart
    // (REQ-044-001 regression — previously raw 500 TypeError)
    // ---------------------------------------------------------------

    public function test_store_returns_422_when_tenant_header_missing(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $response = $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ]);

        // Must be 422 with standard envelope — never a raw 500.
        $response->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_destroy_returns_422_when_tenant_header_missing(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->deleteJson('/api/user/v1/wishlist/items/999')
            ->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_move_to_cart_returns_422_when_tenant_header_missing(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/wishlist/items/999/move-to-cart')
            ->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    // ---------------------------------------------------------------
    // 422 — validation on missing / non-existent variant_id
    // ---------------------------------------------------------------

    public function test_store_validates_variant_id_required(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('variant_id');
    }

    public function test_store_validates_variant_id_exists(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => 999999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('variant_id');
    }

    // ---------------------------------------------------------------
    // 200 on index with valid tenant header
    // ---------------------------------------------------------------

    public function test_index_returns_200_with_valid_tenant(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->getJson('/api/user/v1/wishlist/')
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'statusCode', 'data']);
    }

    // ---------------------------------------------------------------
    // Idempotent add — 201 on first add, 200 on re-add (no regression)
    // ---------------------------------------------------------------

    public function test_store_creates_item_on_first_add(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $response = $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['success', 'statusCode', 'data', 'message']);

        // wishlist_items has no user_id column — ownership is asserted through
        // the parent wishlist row.
        $wishlist = Wishlist::where('user_id', $this->user->id)
            ->where('tenant_id', $this->tenant->id)
            ->firstOrFail();

        $this->assertDatabaseHas('wishlist_items', [
            'wishlist_id' => $wishlist->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant->id,
        ]);
    }

    public function test_store_returns_200_on_idempotent_re_add(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // First add — 201.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ])
            ->assertStatus(201);

        // Re-add same variant — 200, no duplicate row.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ])
            ->assertStatus(200);

        // Only one row for this wishlist+variant pair.
        $wishlist = Wishlist::where('user_id', $this->user->id)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        $this->assertEquals(1, WishlistItem::where('wishlist_id', $wishlist->id)->count());
    }

    // ---------------------------------------------------------------
    // 404 — destroy / moveToCart for variant not in the wishlist
    // ---------------------------------------------------------------

    public function test_destroy_returns_404_for_variant_not_in_wishlist(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->deleteJson("/api/user/v1/wishlist/items/{$variant->id}")
            ->assertStatus(404)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_move_to_cart_returns_404_for_variant_not_in_wishlist(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson("/api/user/v1/wishlist/items/{$variant->id}/move-to-cart")
            ->assertStatus(404)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    // ---------------------------------------------------------------
    // 200 — successful destroy
    // ---------------------------------------------------------------

    public function test_destroy_removes_item_from_wishlist(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // Add the item first.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ])
            ->assertStatus(201);

        // Now remove it.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->deleteJson("/api/user/v1/wishlist/items/{$variant->id}")
            ->assertStatus(200);

        // Item should be gone.
        $wishlist = Wishlist::where('user_id', $this->user->id)
            ->where('tenant_id', $this->tenant->id)
            ->first();

        $this->assertEquals(0, WishlistItem::where('wishlist_id', $wishlist->id)->count());
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function createActiveVariant(int $tenantId): ProductVariant
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'test-prod-'.uniqid(),
            'slug' => 'test-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        // Create the required en translation.
        DB::table('product_translations')->insert([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => 'Test Product '.uniqid(),
            'slug' => 'test-product-'.uniqid(),
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'test-variant-'.uniqid(),
            'price' => '19.99',
            'is_active' => true,
        ]);
    }
}
