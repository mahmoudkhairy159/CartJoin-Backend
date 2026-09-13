<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class CartStockIntegrityTest extends TestCase
{
    use CreatesActiveVariant;
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'CSTK_T',
            'email' => 'cstk-tenant@example.test',
            'phone' => '+8930000001',
            'is_active' => 1,
        ]);

        $this->user = User::create([
            'name' => 'Stock Test Buyer',
            'email' => 'cstk.buyer@example.test',
            'phone' => '+8930000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);

        // Seed a currency row.
        Currency::create([
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
            'exchange_rate' => '1.00',
            'is_active' => 1,
        ]);
    }

    // ---------------------------------------------------------------
    // insufficient-stock issue surfaced via validate()
    // When a cart item's quantity exceeds available stock, the
    // insufficient-stock code appears in issues[].
    // ---------------------------------------------------------------

    public function test_validate_shows_insufficient_stock_when_quantity_exceeds_available(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // Seed an inventory location + balance with on_hand=3, reserved=0.
        $location = InventoryLocation::create([
            'tenant_id' => $this->tenant->id,
            'code' => 'CSTK-LOC-1',
            'type' => InventoryLocationType::WAREHOUSE,
            'is_active' => true,
        ]);

        InventoryBalance::create([
            'variant_id' => $variant->id,
            'tenant_id' => $this->tenant->id,
            'location_id' => $location->id,
            'on_hand' => 3,
            'reserved' => 0,
        ]);

        // Create a cart and directly seed a cart item with quantity=5 (>3 available).
        $cart = Cart::create([
            'user_id' => $this->user->id,
            'tenant_id' => $this->tenant->id,
            'currency_id' => Currency::first()->id,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'shipping_total' => 0,
            'grand_total' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant->id,
            'quantity' => 5,
            'unit_price' => 0,
            'line_total' => 0,
        ]);

        // Call validate() directly — inventory check now lives in the service.
        $service = app(CartServiceInterface::class);
        $result = $service->validate($cart);

        $this->assertFalse($result->ready);
        $stockIssues = array_filter($result->issues, fn ($i) => $i['code'] === 'insufficient-stock');
        $this->assertNotEmpty($stockIssues, 'Expected insufficient-stock issue code');
    }

    // ---------------------------------------------------------------
    // insufficient-stock when available is zero
    // ---------------------------------------------------------------

    public function test_validate_shows_insufficient_stock_when_available_is_zero(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // Seed inventory with zero stock.
        $location = InventoryLocation::create([
            'tenant_id' => $this->tenant->id,
            'code' => 'CSTK-LOC-2',
            'type' => InventoryLocationType::WAREHOUSE,
            'is_active' => true,
        ]);

        InventoryBalance::create([
            'variant_id' => $variant->id,
            'tenant_id' => $this->tenant->id,
            'location_id' => $location->id,
            'on_hand' => 0,
            'reserved' => 0,
        ]);

        $cart = Cart::create([
            'user_id' => $this->user->id,
            'tenant_id' => $this->tenant->id,
            'currency_id' => Currency::first()->id,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'shipping_total' => 0,
            'grand_total' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price' => 0,
            'line_total' => 0,
        ]);

        $service = app(CartServiceInterface::class);
        $result = $service->validate($cart);

        $this->assertFalse($result->ready);
        $stockIssues = array_filter($result->issues, fn ($i) => $i['code'] === 'insufficient-stock');
        $this->assertNotEmpty($stockIssues);
    }

    // ---------------------------------------------------------------
    // max_items cap — adding a (max_items + 1)th distinct variant
    // is rejected with 422 and the cart's line count is unchanged.
    // ---------------------------------------------------------------

    public function test_store_rejects_item_when_max_items_cap_reached(): void
    {
        // Override the cap to a small value for the test.
        config(['cart.max_items' => 2]);

        // Create two variants and seed a cart with two existing distinct lines.
        $variant1 = $this->createActiveVariant($this->tenant->id);
        $variant2 = $this->createActiveVariant($this->tenant->id);
        $variant3 = $this->createActiveVariant($this->tenant->id);

        $cart = Cart::create([
            'user_id' => $this->user->id,
            'tenant_id' => $this->tenant->id,
            'currency_id' => Currency::first()->id,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'shipping_total' => 0,
            'grand_total' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant1->id,
            'quantity' => 1,
            'unit_price' => 0,
            'line_total' => 0,
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant2->id,
            'quantity' => 1,
            'unit_price' => 0,
            'line_total' => 0,
        ]);

        // Attempt to add a 3rd distinct variant — should be rejected.
        $response = $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant3->id,
                'quantity' => 1,
            ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['success', 'statusCode', 'message']);

        // The cart must still have exactly 2 lines.
        $this->assertEquals(2, CartItem::where('cart_id', $cart->id)->count());
    }

    // ---------------------------------------------------------------
    // max_items cap — quantity bump on existing variant is exempt
    // The addItem() existing-branch returns BEFORE the cap check.
    // ---------------------------------------------------------------

    public function test_store_allows_quantity_bump_when_max_items_cap_reached(): void
    {
        config(['cart.max_items' => 1]);

        $variant = $this->createActiveVariant($this->tenant->id);

        // Seed a cart with one existing item.
        $cart = Cart::create([
            'user_id' => $this->user->id,
            'tenant_id' => $this->tenant->id,
            'currency_id' => Currency::first()->id,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'shipping_total' => 0,
            'grand_total' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price' => 0,
            'line_total' => 0,
        ]);

        // Adding the same variant hits the existing-branch in addItem().
        // That branch sums quantity and returns BEFORE the max_items cap check.
        // This exercises the cap exemption path.
        $response = $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 3,
            ]);

        // Should NOT be a cap rejection — the existing branch is exempt.
        $response->assertStatus(200);

        // Verify the quantity was summed (1 + 3 = 4).
        $this->assertEquals(4, (int) CartItem::where('cart_id', $cart->id)->value('quantity'));

        // Still exactly 1 distinct line.
        $this->assertEquals(1, CartItem::where('cart_id', $cart->id)->count());
    }
}
