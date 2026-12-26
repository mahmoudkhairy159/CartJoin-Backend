<?php

declare(strict_types=1);

namespace Modules\Wishlist\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;
use Tests\TestCase;

class WishlistTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $userA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'WISO_A',
            'email' => 'wiso-a@example.test',
            'phone' => '+8920000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'WISO_B',
            'email' => 'wiso-b@example.test',
            'phone' => '+8920000002',
            'is_active' => 1,
        ]);

        $this->userA = User::create([
            'name' => 'Tenant A Buyer',
            'email' => 'wiso.buyer.a@example.test',
            'phone' => '+8920000003',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    // ---------------------------------------------------------------
    // Cross-tenant add — MUST return 404 (Principle I)
    // A variant owned by tenant B cannot be added to tenant A's wishlist.
    // ---------------------------------------------------------------

    public function test_store_returns_404_for_cross_tenant_variant(): void
    {
        // Create a variant owned by Tenant B.
        $variantB = $this->createActiveVariant($this->tenantB->id);

        // Attempt to add it to Tenant A's wishlist.
        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variantB->id,
            ]);

        $response->assertStatus(404)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
        $this->postJson('/api/user/v1/wishlist/items', ['variant_id' => $variantB->id + 1000])
            ->assertNotFound()->assertExactJson($response->json());

        // No wishlist *item* may have been created for tenant A. The
        // wishlist container itself is resolved for the acting customer
        // before the variant is checked, so its presence says nothing about
        // whether the rejected add leaked.
        $wishlistA = Wishlist::where('user_id', $this->userA->id)
            ->where('tenant_id', $this->tenantA->id)
            ->first();

        $this->assertSame(
            0,
            $wishlistA === null ? 0 : $wishlistA->items()->count(),
        );
    }

    // ---------------------------------------------------------------
    // Same-tenant add — still works (no regression)
    // ---------------------------------------------------------------

    public function test_store_creates_item_for_same_tenant_variant(): void
    {
        $variantA = $this->createActiveVariant($this->tenantA->id);

        $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variantA->id,
            ])
            ->assertOk();

        $wishlistA = Wishlist::where('user_id', $this->userA->id)
            ->where('tenant_id', $this->tenantA->id)
            ->first();

        $this->assertNotNull($wishlistA);
        $this->assertEquals(1, WishlistItem::where('wishlist_id', $wishlistA->id)->count());
    }

    // ---------------------------------------------------------------
    // Same-tenant variant — is_available is true (no regression)
    // ---------------------------------------------------------------

    public function test_index_shows_same_tenant_item_as_available(): void
    {
        $variantA = $this->createActiveVariant($this->tenantA->id);

        // Add the item.
        $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variantA->id,
            ])
            ->assertOk();

        // List the wishlist and check is_available on the item.
        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/wishlist/')
            ->assertStatus(200);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertTrue((bool) $items[0]['is_available']);
    }

    // ---------------------------------------------------------------
    // Legacy cross-tenant item — still LISTED with is_available false
    // ---------------------------------------------------------------

    public function test_index_shows_legacy_cross_tenant_item_with_is_available_false(): void
    {
        $variantB = $this->createActiveVariant($this->tenantB->id);

        // Create a Tenant A wishlist.
        $wishlistA = Wishlist::create([
            'user_id' => $this->userA->id,
            'tenant_id' => $this->tenantA->id,
        ]);

        // Directly seed a cross-tenant item (legacy data bypassing service).
        WishlistItem::create([
            'wishlist_id' => $wishlistA->id,
            'tenant_id' => $this->tenantA->id,
            'variant_id' => $variantB->id,
            'added_at' => now(),
        ]);

        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/wishlist/')
            ->assertStatus(200);

        $items = $response->json('data.items');

        // The item is still listed — never hidden.
        $this->assertCount(1, $items);

        // But it is flagged as unavailable.
        $this->assertFalse((bool) $items[0]['is_available']);
    }

    // ---------------------------------------------------------------
    // Move-to-cart on legacy cross-tenant item — 422 (unavailable)
    // ---------------------------------------------------------------

    public function test_move_to_cart_returns_422_for_legacy_cross_tenant_item(): void
    {
        $variantB = $this->createActiveVariant($this->tenantB->id);

        // Create a Tenant A wishlist with a cross-tenant item.
        $wishlistA = Wishlist::create([
            'user_id' => $this->userA->id,
            'tenant_id' => $this->tenantA->id,
        ]);

        $crossItem = WishlistItem::create([
            'wishlist_id' => $wishlistA->id,
            'tenant_id' => $this->tenantA->id,
            'variant_id' => $variantB->id,
            'added_at' => now(),
        ]);

        // Attempt to move-to-cart — should return 422 (unavailable).
        $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson("/api/user/v1/wishlist/items/{$variantB->id}/move-to-cart")
            ->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);

        // Item must still be in the wishlist — not removed.
        $this->assertDatabaseHas('wishlist_items', [
            'id' => $crossItem->id,
        ]);
    }

    // ---------------------------------------------------------------
    // Cross-tenant add — variant where product was reassigned to
    // another tenant (both-column check catches this)
    // ---------------------------------------------------------------

    public function test_store_returns_404_when_variant_product_reassigned_to_another_tenant(): void
    {
        // Create a variant under tenant A, but manually reassign its product
        // to tenant B (simulates a stale denormalized variant.tenant_id).
        $product = Product::create([
            'tenant_id' => $this->tenantB->id,
            'sku' => 'mismatch-prod-'.uniqid(),
            // `name` is translated and NOT NULL; a lone translated `slug`
            // writes a translation row without one.
            'name' => 'Product '.uniqid(),
            'slug' => 'mismatch-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        // Variant's own tenant_id is tenant A (matches wishlist), but product
        // is tenant B — the both-column check must catch this.
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenantA->id,
            'sku' => 'mismatch-var-'.uniqid(),
            'price' => '29.99',
            'is_active' => true,
        ]);

        $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ])
            ->assertStatus(404);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function createActiveVariant(int $tenantId): ProductVariant
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'iso-prod-'.uniqid(),
            // `name` is translated and NOT NULL; a lone translated `slug`
            // writes a translation row without one.
            'name' => 'Product '.uniqid(),
            'slug' => 'iso-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'iso-variant-'.uniqid(),
            'price' => '19.99',
            'is_active' => true,
        ]);
    }
}
