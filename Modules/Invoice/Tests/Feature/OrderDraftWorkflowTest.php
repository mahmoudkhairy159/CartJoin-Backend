<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Invoice\Tests\Feature\Concerns\BuildsMultiVendorCheckoutFixtures;
use Modules\Product\App\Models\ProductVariant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Contracts\TenantCustomerServiceInterface;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class OrderDraftWorkflowTest extends TestCase
{
    use BuildsMultiVendorCheckoutFixtures;
    use RefreshDatabase;

    private const STAFF_DRAFTS = '/api/tenant/v1/order-drafts';

    private const BUYER_DRAFTS = '/api/user/v1/order-drafts';

    private const STOREFRONT_ORIGIN = 'https://assisted-checkout.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCheckoutFixtures();
        config([
            'tenancy.enabled' => true,
            'cart.default_currency' => 'USD',
            'invoice.order_draft_storefronts' => [$this->tenantId => self::STOREFRONT_ORIGIN],
        ]);
        Currency::factory()->usd()->create(['id' => 1]);
        app(TenantCustomerServiceInterface::class)->ensureRelationship($this->user);
    }

    public function test_staff_draft_places_one_invoice_from_draft_lines_and_leaves_buyer_cart_intact(): void
    {
        $variant = $this->stockedVariant();
        $cart = $this->createCart();
        $cartLine = $this->addCartItem($cart, $this->createActiveVariant(), 3, '9.00');
        $draft = $this->createDraft($variant);

        $uri = self::BUYER_DRAFTS.'/'.$draft;
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $this->getJson($uri)->assertOk()->assertJsonPath('data.items.0.variant_id', $variant->id);

        $checkout = $this->checkoutPayload();
        $this->postJson($uri.'/quote', ['shipping_address' => $checkout['shipping_address']])
            ->assertOk()
            ->assertJsonPath('data.shipping_options.0.id', 1)
            ->assertJsonPath('data.quote', null);

        $quote = $this->postJson($uri.'/quote', $checkout)->assertOk()
            ->assertJsonPath('data.quote.grand_total', '20.00');
        $confirm = [...$checkout, 'quote_revision' => $quote->json('data.quote.revision')];

        $placement = $this->postJson($uri.'/confirm', $confirm)->assertCreated()
            ->assertJsonPath('data.invoice.grand_total', '20.00');
        $invoiceId = $placement->json('data.invoice.id');

        $this->postJson($uri.'/confirm', $confirm)->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->getJson($uri)->assertOk()->assertJsonPath('data.status', 'placed')->assertJsonPath('data.invoice_id', $invoiceId);

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('orders', ['invoice_id' => $invoiceId, 'user_id' => $this->userId, 'tenant_id' => $this->tenantId]);
        $this->assertDatabaseHas('order_items', ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->assertDatabaseHas('inventory_reservations', ['variant_id' => $variant->id, 'quantity' => 2]);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertDatabaseHas('cart_items', ['id' => $cartLine->id, 'cart_id' => $cart->id, 'quantity' => 3]);
    }

    public function test_repriced_draft_requires_reviewing_its_new_quote_before_placement(): void
    {
        $variant = $this->stockedVariant();
        $uri = self::BUYER_DRAFTS.'/'.$this->createDraft($variant);
        $this->actingAs($this->user, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);

        $checkout = $this->checkoutPayload();
        $revision = $this->postJson($uri.'/quote', $checkout)->assertOk()->json('data.quote.revision');
        $variant->update(['price' => '12.00']);

        $stale = $this->postJson($uri.'/confirm', [...$checkout, 'quote_revision' => $revision])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['quote_revision']])
            ->assertJsonPath('quote.grand_total', '24.00');
        $this->assertNotSame($revision, $stale->json('quote.revision'));
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('inventory_reservations', 0);

        $this->postJson($uri.'/confirm', [...$checkout, 'quote_revision' => $stale->json('quote.revision')])
            ->assertCreated()
            ->assertJsonPath('data.invoice.grand_total', '24.00');
    }

    public function test_draft_is_hidden_from_another_buyer_in_the_same_store(): void
    {
        $uri = self::BUYER_DRAFTS.'/'.$this->createDraft($this->stockedVariant());
        $otherBuyer = User::factory()->create(['tenant_id' => $this->tenantId]);

        $this->actingAs($otherBuyer, 'user-api')->withHeader('X-Tenant-ID', (string) $this->tenantId);
        $this->getJson($uri)->assertNotFound();
        $this->postJson($uri.'/quote', $this->checkoutPayload())->assertNotFound();
        $this->postJson($uri.'/confirm', [...$this->checkoutPayload(), 'quote_revision' => str_repeat('a', 64)])->assertNotFound();
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_staff_without_draft_permission_cannot_create_one(): void
    {
        $staff = TenantAdmin::factory()->forTenant($this->tenantId)->create();

        $this->actingAs($staff, 'tenant-api')
            ->postJson(self::STAFF_DRAFTS, $this->draftPayload($this->stockedVariant()))
            ->assertForbidden();
        $this->assertDatabaseCount('order_drafts', 0);
    }

    private function stockedVariant(): ProductVariant
    {
        $variant = $this->createActiveVariant();
        app(InventoryServiceInterface::class)->initBalance($variant)->update(['on_hand' => 8]);

        return $variant;
    }

    private function createDraft(ProductVariant $variant): string
    {
        $role = TenantRole::create([
            'tenant_id' => $this->tenantId,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['order-drafts.manage'],
        ]);
        $staff = TenantAdmin::factory()->forTenant($this->tenantId)->create(['role_id' => $role->id]);

        $response = $this->actingAs($staff, 'tenant-api')
            ->postJson(self::STAFF_DRAFTS, $this->draftPayload($variant))
            ->assertCreated();
        $id = $response->json('data.id');
        $response->assertJsonPath('data.share_url', self::STOREFRONT_ORIGIN.'/order-drafts/'.$id);

        return $id;
    }

    private function draftPayload(ProductVariant $variant): array
    {
        return [
            'user_id' => $this->userId,
            'request_key' => (string) Str::uuid(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2]],
        ];
    }

    private function checkoutPayload(): array
    {
        $checkout = $this->validCheckoutData();
        $checkout['shipping_address']['phone'] = '+201001234567';

        return [...$checkout, 'payment_method' => 'cod'];
    }
}
