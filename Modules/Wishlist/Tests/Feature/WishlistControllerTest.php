<?php

declare(strict_types=1);

namespace Modules\Wishlist\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Wishlist\App\Contracts\WishlistServiceInterface;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;
use RuntimeException;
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

        config(['tenancy.storefront_channel_hosts' => ['wishlist.example.test' => $this->tenant->id]]);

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
    // Storefront host resolution without an explicit tenant header.
    public function test_store_resolves_the_tenant_from_the_storefront_host(): void
    {
        $variant = $this->createActiveVariant($this->tenant->id);

        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('http://wishlist.example.test/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ])
            ->assertOk();

        $this->assertDatabaseHas('wishlists', [
            'user_id' => $this->user->id,
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_destroy_without_a_tenant_header_answers_not_found_for_an_unknown_variant(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->deleteJson('http://wishlist.example.test/api/user/v1/wishlist/items/999')
            ->assertNotFound()
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    public function test_move_to_cart_without_a_tenant_header_answers_not_found_for_an_unknown_variant(): void
    {
        $this
            ->actingAs($this->user, 'user-api')
            ->postJson('http://wishlist.example.test/api/user/v1/wishlist/items/999/move-to-cart')
            ->assertNotFound()
            ->assertJsonStructure(['success', 'statusCode', 'message']);
    }

    // ---------------------------------------------------------------
    // 422 — validation on missing / malformed variant_id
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

    public function test_store_validates_variant_id_shape_before_resolving_ownership(): void
    {
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenant->id);
        foreach ([0, -1, 'oops', null, [1]] as $invalid) {
            $this->postJson('/api/user/v1/wishlist/items', ['variant_id' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('variant_id');
        }
    }

    public function test_unexpected_wishlist_failures_never_return_internal_messages(): void
    {
        $this->mock(WishlistServiceInterface::class)
            ->shouldReceive('getOrCreateForUser')->times(4)
            ->andThrow(new RuntimeException('Synthetic private persistence detail'));
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenant->id);
        $url = '/api/user/v1/wishlist';
        foreach ([
            $this->getJson($url),
            $this->postJson($url.'/items', ['variant_id' => $this->createActiveVariant($this->tenant->id)->id]),
            $this->deleteJson($url.'/items/1'),
            $this->postJson($url.'/items/1/move-to-cart'),
        ] as $response) {
            $response->assertInternalServerError()->assertJsonPath('success', false)
                ->assertJsonPath('message', __('basemodule::app.something-went-wrong'))
                ->assertDontSee('Synthetic private persistence detail');
        }
    }

    public function test_vetoed_wishlist_deletion_rolls_back_the_cart_and_never_reports_success(): void
    {
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $variant = $this->createActiveVariant($this->tenant->id);
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenant->id);
        $this->postJson('/api/user/v1/wishlist/items', ['variant_id' => $variant->id])->assertOk();
        WishlistItem::deleting(static fn (WishlistItem $item): bool => $item->variant_id !== $variant->id);

        $url = "/api/user/v1/wishlist/items/{$variant->id}";
        $this->postJson($url.'/move-to-cart')->assertStatus(500)->assertJsonPath('success', false);
        $this->assertDatabaseCount('cart_items', 0);
        $this->deleteJson($url)->assertStatus(500)->assertJsonPath('success', false);
        $this->assertDatabaseHas('wishlist_items', ['variant_id' => $variant->id]);
    }

    public function test_moving_a_saved_item_into_a_full_cart_keeps_both_lists_intact(): void
    {
        config(['cart.max_items' => 1]);
        Currency::create([
            'code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1,
        ]);
        $inCart = $this->createActiveVariant($this->tenant->id);
        $saved = $this->createActiveVariant($this->tenant->id);
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenant->id);
        $this->postJson('/api/user/v1/cart/items', ['variant_id' => $inCart->id, 'quantity' => 1])->assertCreated();
        $this->postJson('/api/user/v1/wishlist/items', ['variant_id' => $saved->id])->assertOk();

        $this->postJson("/api/user/v1/wishlist/items/{$saved->id}/move-to-cart")
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)
            ->assertJsonPath('message', __('cart::app.cart-item.limit-reached'));

        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('cart_items', ['variant_id' => $inCart->id, 'quantity' => 1]);
        $this->assertDatabaseCount('wishlist_items', 1);
        $this->assertDatabaseHas('wishlist_items', ['variant_id' => $saved->id]);
    }

    public function test_full_wishlist_keeps_existing_items_idempotent_and_rejects_new_items(): void
    {
        config(['wishlist.max_items' => 1]);
        $first = $this->createActiveVariant($this->tenant->id);
        $second = $this->createActiveVariant($this->tenant->id);
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-Id', (string) $this->tenant->id);
        $url = '/api/user/v1/wishlist/items';
        $this->postJson($url, ['variant_id' => $first->id])->assertOk();
        $this->postJson($url, ['variant_id' => $first->id])->assertOk();
        $this->postJson($url, ['variant_id' => $second->id])->assertUnprocessable()
            ->assertJsonPath('message', __('wishlist::app.wishlist.items.limit-reached'));
        $this->assertDatabaseCount('wishlist_items', 1);
        $this->assertDatabaseHas('wishlist_items', ['variant_id' => $first->id]);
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
    // Idempotent add — 200 on first add, 200 on re-add (no regression)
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

        $response->assertOk()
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

        // First add — 200.
        $this
            ->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-Id', (string) $this->tenant->id)
            ->postJson('/api/user/v1/wishlist/items', [
                'variant_id' => $variant->id,
            ])
            ->assertOk();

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
            ->assertOk();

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

    public function test_disabled_addition_still_hides_unknown_variants_and_precedes_page_validation(): void
    {
        $url = '/api/user/v1/wishlist/items';
        $variant = $this->createActiveVariant($this->tenant->id);
        $this->mock(FeaturePolicyServiceInterface::class)
            ->shouldReceive('assertAvailable')->with($this->tenant->id, 'customer.wishlist.add', $this->user->id)
            ->twice()->andThrow(new FeatureUnavailableException('customer.wishlist.add', 'not_included'));
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($url.'?page=0', ['variant_id' => 999999])->assertNotFound();
        $this->postJson($url, ['variant_id' => $variant->id])->assertForbidden();
        $this->postJson($url.'?page=0', ['variant_id' => $variant->id])->assertForbidden();
        $this->assertDatabaseCount('wishlist_items', 0);
    }

    public function test_invalid_wishlist_pages_check_auth_and_ownership_without_changing_items(): void
    {
        $url = '/api/user/v1/wishlist';
        $variant = $this->createActiveVariant($this->tenant->id);
        $input = ['variant_id' => $variant->id];
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($url.'?page=0')->assertUnauthorized();
        $this->actingAs($this->user, 'user-api');
        $this->getJson($url.'?page=0&per_page[]=1')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->postJson($url.'/items?perPage=-1', $input)->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->postJson($url.'/items?page=0', ['variant_id' => 999999])->assertNotFound();
        $this->deleteJson($url.'/items/'.$variant->id.'?page=0')->assertNotFound();
        $this->deleteJson($url.'/items/bad')->assertNotFound();
        $this->postJson($url.'/items/bad/move-to-cart')->assertNotFound();
        $this->assertDatabaseCount('wishlist_items', 0);

        $this->postJson($url.'/items?perPage=101', $input)->assertOk()->assertJsonPath('data.pagination.per_page', 100);
        $this->deleteJson($url.'/items/'.$variant->id.'?page[]=2&per_page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->assertDatabaseCount('wishlist_items', 1);
        $this->getJson($url.'?perPage=1')->assertOk()->assertJsonPath('data.pagination.per_page', 1)->assertJsonCount(1, 'data.items');
        $this->deleteJson($url.'/items/'.$variant->id.'?perPage=3')->assertOk()->assertJsonPath('data.pagination.per_page', 3);
        $this->assertDatabaseCount('wishlist_items', 0);
    }

    public function test_index_pages_saved_items_and_keeps_membership_for_all_cards(): void
    {
        $first = $this->createActiveVariant($this->tenant->id);
        $second = $this->createActiveVariant($this->tenant->id);
        $this->actingAs($this->user, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        foreach ([$first, $second] as $variant) {
            $this->postJson('/api/user/v1/wishlist/items', ['variant_id' => $variant->id])->assertOk();
        }

        $this->getJson('/api/user/v1/wishlist?page=2&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items_count', 2)
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.variant_ids', [$first->id, $second->id]);
    }

    private function createActiveVariant(int $tenantId): ProductVariant
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'sku' => 'test-prod-'.uniqid(),
            // `name` is translated and NOT NULL; a lone translated `slug`
            // writes a translation row without one.
            'name' => 'Product '.uniqid(),
            'slug' => 'test-prod-'.uniqid(),
            'status' => ProductStatus::ACTIVE->value,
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
