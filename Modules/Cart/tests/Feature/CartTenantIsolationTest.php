<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class CartTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $userA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'CISO_A',
            'email' => 'ciso-a@example.test',
            'phone' => '+8920000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CISO_B',
            'email' => 'ciso-b@example.test',
            'phone' => '+8920000002',
            'is_active' => 1,
        ]);

        $this->userA = User::create([
            'name' => 'Tenant A Buyer',
            'email' => 'ciso.buyer.a@example.test',
            'phone' => '+8920000003',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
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
    // Cross-tenant add — MUST return 404 (Principle I)
    // A variant owned by tenant B cannot be added to tenant A's cart.
    // ---------------------------------------------------------------

    public function test_store_returns_404_for_cross_tenant_variant(): void
    {
        // Create a variant owned by Tenant B.
        $variantB = $this->createActiveVariant($this->tenantB->id);

        // Attempt to add it to Tenant A's cart.
        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variantB->id,
            ]);

        // 404 — treated as "cart item not found" (never 422 or 201).
        $response->assertStatus(404)
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    // ---------------------------------------------------------------
    // Cross-tenant add — variant where product was reassigned to
    // another tenant (both-column check catches this)
    // ---------------------------------------------------------------

    public function test_store_returns_404_when_variant_product_reassigned_to_another_tenant(): void
    {
        // Create a product under tenant B, but a variant with tenant_id = tenant A.
        $product = Product::create([
            'tenant_id' => $this->tenantB->id,
            'sku' => 'mismatch-prod-'.uniqid(),
            'slug' => 'mismatch-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        DB::table('product_translations')->insert([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => 'Mismatch Product '.uniqid(),
            'slug' => 'mismatch-product-'.uniqid(),
        ]);

        // Variant's own tenant_id matches tenant A (the buyer's tenant), but
        // product.tenant_id is tenant B — the both-column check must catch this.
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
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
            ])
            ->assertStatus(404);
    }

    // ---------------------------------------------------------------
    // Same-tenant add — still works (no regression)
    // ---------------------------------------------------------------

    public function test_store_creates_item_for_same_tenant_variant(): void
    {
        $variantA = $this->createActiveVariant($this->tenantA->id);

        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variantA->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['success', 'statusCode', 'data', 'message']);
    }

    // ---------------------------------------------------------------
    // Same-tenant variant — is_available is true (§7.1 fix — previously
    // always false because product->is_active was a non-existent column)
    // ---------------------------------------------------------------

    public function test_index_shows_same_tenant_item_as_available(): void
    {
        $variantA = $this->createActiveVariant($this->tenantA->id);

        // Add the item.
        $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variantA->id,
            ])
            ->assertStatus(201);

        // List the cart and check is_available on the item.
        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/cart')
            ->assertStatus(200);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertTrue((bool) $items[0]['is_available']);
    }

    // ---------------------------------------------------------------
    // Legacy cross-tenant item — still LISTED with is_available false
    // and product-cross-tenant in issues
    // ---------------------------------------------------------------

    public function test_index_shows_legacy_cross_tenant_item_with_is_available_false(): void
    {
        $variantB = $this->createActiveVariant($this->tenantB->id);

        // Create a Tenant A cart.
        $cartA = Cart::create([
            'user_id' => $this->userA->id,
            'tenant_id' => $this->tenantA->id,
            'currency_id' => Currency::first()->id,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'shipping_total' => 0,
            'grand_total' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        // Directly seed a cross-tenant item (legacy data bypassing service).
        CartItem::create([
            'cart_id' => $cartA->id,
            'tenant_id' => $this->tenantA->id,
            'variant_id' => $variantB->id,
            'quantity' => 1,
            'unit_price' => 0,
            'line_total' => 0,
        ]);

        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/cart')
            ->assertStatus(200);

        $items = $response->json('data.items');

        // The item is still listed — never hidden.
        $this->assertCount(1, $items);

        // It is flagged as unavailable.
        $this->assertFalse((bool) $items[0]['is_available']);

        // And carries the product-cross-tenant issue code.
        $this->assertContains('product-cross-tenant', $items[0]['issues']);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function createActiveVariant(int $tenantId): ProductVariant
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'ciso-prod-'.uniqid(),
            'slug' => 'ciso-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
        ]);

        DB::table('product_translations')->insert([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => 'Cart Iso Product '.uniqid(),
            'slug' => 'cart-iso-product-'.uniqid(),
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'ciso-variant-'.uniqid(),
            'price' => '19.99',
            'is_active' => true,
        ]);
    }
}
