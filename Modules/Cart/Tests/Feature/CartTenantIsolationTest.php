<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class CartTenantIsolationTest extends TestCase
{
    use CreatesActiveVariant;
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
                // StoreCartItemRequest requires `quantity`.
                'quantity' => 1,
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
        // `name` and `slug` are translated attributes: passing `slug` at the
        // top level wrote a translation row with no name, which the column's
        // NOT NULL constraint rejected before the insert below ran.
        $product = Product::create([
            'tenant_id' => $this->tenantB->id,
            'sku' => 'mismatch-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
            'en' => [
                'name' => 'Mismatch Product '.uniqid(),
                'slug' => 'mismatch-prod-'.uniqid(),
            ],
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
                // StoreCartItemRequest requires `quantity`.
                'quantity' => 1,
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
                // StoreCartItemRequest requires `quantity`.
                'quantity' => 1,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['success', 'statusCode', 'data', 'message']);
    }

    // ---------------------------------------------------------------
    // Same-tenant variant — is_available is true (§7.1 fix — previously
    // always false because product->is_active was a non-existent column)
    // ---------------------------------------------------------------

    public function test_checkout_persistence_contracts_are_bound(): void
    {
        self::assertInstanceOf(\Modules\Cart\App\Repositories\CartRepository::class, app(\Modules\Cart\App\Contracts\CartRepositoryInterface::class));
        self::assertInstanceOf(\Modules\Cart\App\Repositories\CartRecoveryRepository::class, app(\Modules\Cart\App\Contracts\CartRecoveryRepositoryInterface::class));
        self::assertInstanceOf(\Modules\Cart\App\Repositories\GuestShoppingRepository::class, app(\Modules\Cart\App\Contracts\GuestShoppingRepositoryInterface::class));
        self::assertInstanceOf(\Modules\Cart\App\Repositories\CohortClaimFactsRepository::class, app(\Modules\Cart\App\Contracts\CohortClaimFactsRepositoryInterface::class));
    }

    public function test_reset_deletes_only_matching_tenant_lines_even_without_global_scope(): void
    {
        $cart = Cart::create([
            'tenant_id' => $this->tenantA->id, 'user_id' => $this->userA->id, 'currency_id' => Currency::first()->id,
            'subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0, 'shipping_total' => 0, 'grand_total' => 0,
            'expires_at' => now()->addDay(),
        ]);
        foreach ([$this->tenantA, $this->tenantB] as $tenant) {
            CartItem::create([
                'cart_id' => $cart->id, 'tenant_id' => $tenant->id, 'variant_id' => $this->createActiveVariant($tenant->id)->id,
                'quantity' => 1, 'unit_price' => 0, 'line_total' => 0,
            ]);
        }
        app(\Modules\Cart\App\Contracts\CartServiceInterface::class)->clearAfterCheckout($cart);
        self::assertSame([$this->tenantB->id], CartItem::query()->where('cart_id', $cart->id)->pluck('tenant_id')->all());
    }

    public function test_central_snapshot_keeps_legacy_lines_without_exposing_foreign_variants_or_products(): void
    {
        $cart = Cart::create([
            'tenant_id' => $this->tenantA->id, 'user_id' => $this->userA->id, 'currency_id' => Currency::first()->id,
            'subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0, 'shipping_total' => 0, 'grand_total' => 0,
            'expires_at' => now()->addDay(),
        ]);
        $local = $this->createActiveVariant($this->tenantA->id);
        $foreign = $this->createActiveVariant($this->tenantB->id);
        $reassigned = $this->createActiveVariant($this->tenantA->id);
        $reassigned->forceFill(['product_id' => $foreign->product_id])->save();
        foreach ([$local, $foreign, $reassigned] as $variant) {
            CartItem::create([
                'cart_id' => $cart->id, 'tenant_id' => $cart->tenant_id, 'variant_id' => $variant->id,
                'quantity' => 1, 'unit_price' => 0, 'line_total' => 0,
            ]);
        }

        $snapshot = app(\Modules\Cart\App\Contracts\CartRepositoryInterface::class)->loadBasket($cart);
        $lines = $snapshot->items->keyBy('variant_id');
        self::assertCount(3, $lines);
        self::assertSame($local->product_id, $lines[$local->id]->variant->product->id);
        self::assertNull($lines[$foreign->id]->variant);
        self::assertNull($lines[$reassigned->id]->variant->product);
    }

    public function test_unsaved_draft_lines_are_preserved_and_checked_against_the_basket_tenant(): void
    {
        $variant = $this->createActiveVariant($this->tenantA->id)->load('product');
        $cart = new Cart(['tenant_id' => $this->tenantA->id, 'user_id' => $this->userA->id]);
        $line = new CartItem(['tenant_id' => $cart->tenant_id, 'variant_id' => $variant->id, 'quantity' => 2]);
        $line->setAttribute('id', $variant->id)->setRelation('variant', $variant);
        $cart->setRelation('items', $line->newCollection([$line]));

        $service = app(\Modules\Cart\App\Contracts\CartServiceInterface::class);
        $service->validate($cart);
        self::assertSame($line, $cart->items->sole());

        $line->tenant_id = $this->tenantB->id;
        $result = $service->validate($cart);
        self::assertFalse($result->ready);
        self::assertContains(['item_id' => $variant->id, 'code' => 'product-cross-tenant'], $result->issues);
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_index_shows_same_tenant_item_as_available(): void
    {
        $variantA = $this->createActiveVariant($this->tenantA->id);

        // Add the item.
        $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variantA->id,
                // StoreCartItemRequest requires `quantity`.
                'quantity' => 1,
            ])
            ->assertStatus(201);

        // List the cart and check is_available on the item.
        $response = $this
            ->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenantA->id)
            ->getJson('/api/user/v1/cart')
            ->assertStatus(200);

        // Nested JsonResource collections serialize as the item array.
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

        // Nested JsonResource collections serialize as the item array.
        $items = $response->json('data.items');

        // The item is still listed — never hidden.
        $this->assertCount(1, $items);

        // It is flagged as unavailable.
        $this->assertFalse((bool) $items[0]['is_available']);

        // The issue code is `variant-deleted`, not `product-cross-tenant`:
        // under tenant scoping the foreign variant is simply not loadable
        // from tenant A, so CartItem::issues() reports it as gone before it
        // can compare tenant ids. `product-cross-tenant` remains reachable
        // only where the variant itself is readable and its product is not.
        $this->assertContains('variant-deleted', $items[0]['issues']);
    }
}
