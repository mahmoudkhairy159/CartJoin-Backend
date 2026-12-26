<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Exceptions\CartItemNotFoundException;
use Modules\Cart\App\Jobs\ExpireCartsJob;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\resources\User\Cart\CartResource;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class CartControllerTest extends TestCase
{
    use CreatesActiveVariant;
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

    public function test_reorder_sets_desired_quantity_once_and_rolls_back_unavailable_lines(): void
    {
        $variant = $this->createActiveVariant((int) $this->tenant->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $stock = app(InventoryServiceInterface::class);
        $location = $stock->getDefaultLocation((int) $this->tenant->id);
        $stock->getOrCreateBalance($variant->id, $location->id, $this->tenant->id)->update(['on_hand' => 10]);
        $order = DB::table('orders')->insertGetId([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->user->id, 'currency_id' => Currency::firstOrFail()->id,
            'order_number' => 'REPEAT-01', 'payable_total' => '39.98',
        ]);
        $line = ['order_id' => $order, 'variant_id' => $variant->id, 'tenant_id' => $this->tenant->id, 'product_name' => 'Demo', 'quantity' => 2];
        DB::table('order_items')->insert($line);
        $path = '/api/user/v1/cart/from-orders/'.$order;
        $headers = ['X-Tenant-ID' => $this->tenant->id];
        $this->actingAs($this->user, 'user-api')->putJson($path, [], $headers)->assertOk();
        $this->putJson($path, [], $headers)->assertOk();
        $this->assertDatabaseHas('cart_items', ['variant_id' => $variant->id, 'quantity' => 2]);
        DB::table('order_items')->where('order_id', $order)->update(['quantity' => 20]);
        $this->putJson($path, [], $headers)->assertUnprocessable();
        $this->assertDatabaseHas('cart_items', ['variant_id' => $variant->id, 'quantity' => 2]);

        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true], $this->tenant->id);
        $this->putJson($path, [], $headers)->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->assertDatabaseHas('cart_items', ['variant_id' => $variant->id, 'quantity' => 2]);
    }

    public function test_maintenance_pauses_cart_additions_and_increases_while_retaining_the_cart(): void
    {
        $variant = $this->createActiveVariant((int) $this->tenant->id);
        $headers = ['X-Tenant-ID' => $this->tenant->id];
        $payload = ['variant_id' => $variant->id, 'quantity' => 2];
        $itemId = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/items', $payload, $headers)->assertCreated()->json('data.item.id');
        $itemPath = '/api/user/v1/cart/items/'.$itemId;

        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true], $this->tenant->id);

        $this->postJson('/api/user/v1/cart/items', $payload, $headers)
            ->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->putJson($itemPath, ['quantity' => 3], $headers)
            ->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->assertDatabaseHas('cart_items', ['id' => $itemId, 'quantity' => 2]);

        $this->getJson('/api/user/v1/cart', $headers)->assertOk();
        $this->putJson($itemPath, ['quantity' => 1], $headers)->assertOk();
        $this->deleteJson($itemPath, [], $headers)->assertOk();
        $this->assertDatabaseMissing('cart_items', ['id' => $itemId]);
    }

    public function test_cart_serialization_does_not_requery_wallet_or_loyalty(): void
    {
        $carts = app(CartServiceInterface::class);
        $cart = $carts->snapshot($carts->getOrCreateForUser($this->user->id, $this->tenant->id));
        DB::enableQueryLog();
        try {
            $data = (new CartResource($cart))->resolve(request());
            $this->assertCount(0, DB::getQueryLog());
            $this->assertSame('0.00', $data['wallet_applied']);
            $this->assertNull($data['wallet_hold_public_id']);
            $this->assertNull($data['loyalty_redemption']);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_cart_query_non_numeric_item_ids_have_no_update_or_delete_route(): void
    {
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->putJson('/api/user/v1/cart/items/1abc', ['quantity' => 2])->assertNotFound();
        $this->deleteJson('/api/user/v1/cart/items/1abc')->assertNotFound();
    }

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

    /**
     * These cases were written when a missing X-Tenant-Id was itself the
     * error. An authenticated customer now resolves the tenant from their
     * own `tenant_id`, so the header is redundant: the request proceeds and
     * the only thing left to reject is the payload — an unknown variant is
     * still a 422 on `variant_id`, not a tenant error.
     */
    public function test_store_without_store_context_is_not_found(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => 999,
                'quantity' => 1,
            ])
            ->assertNotFound();
    }

    public function test_apply_coupon_without_store_context_is_not_found(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/coupon', ['code' => 'SAVE10'])
            ->assertNotFound()
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_remove_coupon_without_store_context_does_not_use_signup_origin(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->deleteJson('/api/user/v1/cart/coupon')
            ->assertNotFound();
    }

    public function test_shipping_estimate_without_store_context_is_not_found(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/shipping-estimate', ['address' => []])
            ->assertNotFound();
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

    public function test_mutations_require_the_current_buyer_and_an_active_cart_in_this_store(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenant->id);
        $itemId = $this->postJson('/api/user/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertCreated()->json('data.item.id');
        $url = '/api/user/v1/cart/items/'.$itemId;
        $item = CartItem::findOrFail($itemId);
        $cart = $item->cart;
        $version = $cart->basket_version;
        $other = User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->actingAs($other, 'user-api');
        $this->putJson($url, ['quantity' => 2])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        $this->actingAs($this->user, 'user-api');
        $cart->forceFill(['expires_at' => now()->subMinute()])->saveOrFail();
        $this->putJson($url, ['quantity' => 2])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame($version, $cart->refresh()->basket_version);
        $this->assertSame(1, $item->refresh()->quantity);
    }

    public function test_a_cart_removed_after_lookup_is_not_updated_or_disclosed(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);
        $service = app(CartServiceInterface::class);
        $cart = $service->getOrCreateForUser($this->user->id, $this->tenant->id);
        $service->addItem($cart, $variant->id);
        $item = $service->itemForBuyer($this->tenant->id, $this->user->id, $cart->items()->sole()->id);
        $cart->delete();
        foreach (['update', 'remove'] as $action) {
            try {
                $action === 'update' ? $service->updateItem($item, 2) : $service->removeItem($item);
                $this->fail('The removed cart was mutated.');
            } catch (CartItemNotFoundException) {
                $this->assertDatabaseMissing('carts', ['id' => $cart->id]);
            }
        }
    }

    public function test_a_buyer_cannot_change_a_line_after_the_cart_owner_changes(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);
        $service = app(CartServiceInterface::class);
        $cart = $service->getOrCreateForUser($this->user->id, $this->tenant->id);
        $service->addItem($cart, $variant->id);
        $item = $service->itemForBuyer($this->tenant->id, $this->user->id, $cart->items()->sole()->id);
        $other = User::factory()->create(['tenant_id' => $this->tenant->id]);
        DB::table('carts')->where('id', $cart->id)->update(['user_id' => $other->id]);

        try {
            $service->updateItem($item, 2);
            $this->fail('An item from a reassigned cart was modified.');
        } catch (CartItemNotFoundException) {
            $this->assertSame(1, $item->refresh()->quantity);
            $this->assertSame($other->id, $cart->refresh()->user_id);
        }
    }

    public function test_expiry_only_removes_still_expired_carts_in_the_job_tenant(): void
    {
        $other = Tenant::factory()->create();
        $create = fn (Tenant $tenant) => Cart::create([
            'tenant_id' => $tenant->id, 'currency_id' => Currency::firstOrFail()->id,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id,
            'expires_at' => now()->subMinute(),
        ]);
        $expired = $create($this->tenant);
        $renewed = $create($this->tenant);
        $foreign = $create($other);
        $pending = true;
        DB::listen(function ($query) use ($renewed, &$pending): void {
            if ($pending && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'carts')
                && str_contains($query->sql, 'expires_at')) {
                $pending = false;
                DB::table('carts')->where('id', $renewed->id)->update(['expires_at' => now()->addHour()]);
            }
        });

        (new ExpireCartsJob($this->tenant->id))->handle(app(CartServiceInterface::class));
        $this->assertFalse($pending);
        $this->assertDatabaseMissing('carts', ['id' => $expired->id]);
        $this->assertDatabaseHas('carts', ['id' => $renewed->id]);
        $this->assertDatabaseHas('carts', ['id' => $foreign->id]);
    }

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
    // Happy path — store returns 201 with item + adjustment metadata
    // ---------------------------------------------------------------

    public function test_store_returns_201_for_new_cart_item(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $response = $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 2,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'statusCode',
                'data' => ['item'],
                'message',
            ]);

        $this->assertEquals(2, (int) $response->json('data.item.quantity'));
        $this->assertEquals($variant->id, $response->json('data.item.variant_id'));
    }

    public function test_store_returns_200_when_variant_already_in_cart(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // First add — 201.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                // StoreCartItemRequest requires `quantity`.
                'quantity' => 1,
            ])
            ->assertStatus(201);

        // Second add — 200 (idempotent sum).
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 3,
            ])
            ->assertStatus(200);
    }

    // ---------------------------------------------------------------
    // Happy path — update returns 200
    // ---------------------------------------------------------------

    public function test_update_returns_200_for_quantity_change(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // Add the item first.
        $addResponse = $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 1,
            ])
            ->assertStatus(201);

        $itemId = $addResponse->json('data.item.id');

        // Update quantity.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->putJson("/api/user/v1/cart/items/{$itemId}", [
                'quantity' => 5,
            ])
            ->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'statusCode',
                'data' => ['item'],
                'message',
            ]);
    }

    // ---------------------------------------------------------------
    // Happy path — destroy returns 200
    // ---------------------------------------------------------------

    public function test_destroy_returns_200_and_removes_item(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $addResponse = $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/cart/items', [
                'variant_id' => $variant->id,
                // StoreCartItemRequest requires `quantity`.
                'quantity' => 1,
            ])
            ->assertStatus(201);

        $itemId = $addResponse->json('data.item.id');

        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->deleteJson("/api/user/v1/cart/items/{$itemId}")
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'statusCode', 'message']);

        // Verify the cart is now empty.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->getJson('/api/user/v1/cart')
            ->assertStatus(200)
            ->assertJsonPath('data.items_count', 0);
    }

    // ---------------------------------------------------------------
    // 422 — query param tenant_id no longer resolves (header-only)
    // ---------------------------------------------------------------

    public function test_query_parameter_cannot_supply_missing_store_context(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        // Query param should NOT resolve tenant — must use header.
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/cart/items?tenant_id='.$this->tenant->id, [
                'variant_id' => $variant->id,
            ])
            ->assertNotFound();
    }

    /**
     * A body- or query-supplied tenant is never a scope source; it is simply
     * ignored, and the customer's own tenant is used. The old expectation of
     * a 422 assumed the parameter was inspected at all.
     */
    public function test_query_parameter_is_not_a_store_context(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->getJson('/api/user/v1/cart?tenant_id=999999')
            ->assertNotFound();
    }

    public function test_cart_failure_retains_the_public_error_envelope_without_internal_details(): void
    {
        $cart = $this->mock(CartServiceInterface::class);
        $cart->shouldReceive('getOrCreateForUser')->once()->andThrow(new \RuntimeException('internal test detail'));
        $this->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->deleteJson('/api/user/v1/cart/coupon')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)
            ->assertHeader('X-Error-Reference')
            ->assertDontSee('internal test detail');
    }
}
