<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Models\Invoice;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * HTTP-level contract for `POST /api/user/v1/checkout`, which Modules/Invoice
 * now owns (it moved here from Modules/Order together with CheckoutService —
 * one checkout is one umbrella invoice over N vendor-split child orders).
 *
 * These tests previously lived in Modules\Order\Tests\Feature\OrderControllerTest;
 * that class keeps only the tenant/admin/vendor Order guard assertions.
 */
class CheckoutControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(ShippingEstimatorInterface::class)
            ->shouldReceive('estimate')->andReturn([['id' => 1, 'cost' => '0.00']]);

        // Checkout reads the tenant from TenantContextInterface, which only
        // InitializeCurrentTenant populates — and that middleware is a no-op
        // while the tenancy rollback switch is off (the test env default).
        config()->set('tenancy.enabled', true);

        $this->tenant = Tenant::factory()->create();

        // The customer surface resolves the tenant from the authenticated
        // user's claim (InitializeCurrentTenant), not from X-Tenant-ID — the
        // buyer must belong to the tenant the cart lives in.
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    // -----------------------------------------------------------------
    // Checkout requires Idempotency-Key header
    // -----------------------------------------------------------------

    public function test_checkout_requires_idempotency_key_header(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', [
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '201012345678',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'country' => 'EG',
            ],
        ], [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath(
            'errors.idempotency_key',
            [__('invoice::app.checkout.idempotency-key-required')],
        );
    }

    /**
     * BE-1: the header lands in invoices.idempotency_key (varchar 255). An
     * overlong key used to pass the presence check and die on insert with a
     * 500; it must be rejected with the project's 422 envelope instead.
     */
    public function test_checkout_rejects_an_idempotency_key_longer_than_255_characters(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', [
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '201012345678',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'country' => 'EG',
            ],
        ], [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => str_repeat('k', 300),
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 422);
        $response->assertJsonPath(
            'errors.idempotency_key',
            [__('invoice::app.checkout.idempotency-key-too-long')],
        );
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => str_repeat('k', 300)]);
    }

    public function test_checkout_rejects_overlong_payment_method(): void
    {
        $this->actingAs($this->user, 'user-api');

        $response = $this->postJson('/api/user/v1/checkout', array_merge($this->checkoutPayload(), [
            'payment_method' => str_repeat('x', 51),
        ]), [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => 'idem-ctl-pm-too-long',
        ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['errors' => ['payment_method'], 'message', 'statusCode']);
    }

    // -----------------------------------------------------------------
    // Checkout response shape: 201 on create, 200 on replay,
    // data = {invoice, payment}
    // -----------------------------------------------------------------

    public function test_checkout_returns_201_then_replays_after_cart_expires_and_new_purchases_pause(): void
    {
        $cart = $this->seedCart();
        $this->bindInventoryMock();
        $offerPolicy = app(EntitlementServiceInterface::class);
        $entitlements = $this->mock(EntitlementServiceInterface::class);
        $entitlements->shouldReceive('scopeVendorOffers')->andReturnUsing($offerPolicy->scopeVendorOffers(...));
        $entitlements->shouldReceive('canStartSales')->with((int) $this->tenant->id)->once()->andReturnTrue();
        $entitlements->shouldReceive('orderPeriodForPlacement')->with((int) $this->tenant->id, 1)->once()->andReturnNull();

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())
            ->method('initiate')
            ->with($this->isInstanceOf(Invoice::class), 'cod')
            ->willReturn(new PaymentInitiationResult('awaiting_confirmation', null, 'proof_required'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $headers = [
            'X-Tenant-ID' => $this->tenant->id,
            'Idempotency-Key' => 'idem-ctl-201-then-200',
        ];

        $first = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(['payment_method' => 'cod']), $headers);

        $first->assertStatus(201);
        $first->assertJsonPath('success', true);
        $first->assertJsonPath('statusCode', 201);
        $first->assertJsonPath('data.payment.status', 'awaiting_confirmation');
        $first->assertJsonPath('data.payment.gateway_reference', 'proof_required');
        $first->assertJsonPath('data.payment.redirect_url', null);
        $first->assertJsonStructure([
            'data' => [
                'invoice' => ['id', 'invoice_number', 'grand_total', 'status', 'orders'],
                'payment' => ['status', 'redirect_url', 'gateway_reference'],
            ],
        ]);

        $invoiceId = (int) $first->json('data.invoice.id');
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'idempotency_key' => 'idem-ctl-201-then-200']);

        $cart->refresh()->forceFill(['expires_at' => now()->subDay()])->save();
        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true], $this->tenant->id);

        // Same key → replay: 200, same invoice, gateway NOT called again.
        $replay = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(['payment_method' => 'cod']), $headers);

        $replay->assertStatus(200);
        $replay->assertJsonPath('statusCode', 200);
        $replay->assertJsonPath('data.invoice.id', $invoiceId);
        $this->assertSame(1, Invoice::where('idempotency_key', 'idem-ctl-201-then-200')->count());

        $this->postJson('/api/user/v1/checkout', $this->checkoutPayload(['payment_method' => 'cod']), [
            ...$headers, 'Idempotency-Key' => 'maintenance-new-checkout',
        ])->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->getJson('/api/user/v1/invoices/'.$invoiceId, $headers)->assertOk();
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'maintenance-new-checkout']);
    }

    public function test_paused_store_returns_a_machine_readable_denial_for_a_new_checkout(): void
    {
        $this->seedCart();
        $this->mock(EntitlementServiceInterface::class)
            ->shouldReceive('canStartSales')->with((int) $this->tenant->id)->once()->andReturnFalse();

        $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(), [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'paused-new-checkout',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code', 'new_purchases_unavailable');

        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'paused-new-checkout']);
    }

    public function test_checkout_returns_503_when_payment_port_is_unbound(): void
    {
        $this->seedCart();
        $this->bindInventoryMock();
        unset($this->app[PaymentInitiatorInterface::class]);

        $response = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(), [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'idem-ctl-503',
            ]);

        $response->assertStatus(503);
        $response->assertJsonPath('success', false);
        $response->assertJsonStructure(['errors' => ['payment', 'invoice_id']]);

        // Invoice + order persist even though no payment was started.
        $this->assertDatabaseHas('invoices', ['idempotency_key' => 'idem-ctl-503']);
        $this->assertDatabaseHas('orders', [
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'idempotency_key' => 'idem-ctl-503',
        ]);
    }

    public function test_checkout_returns_422_with_invoice_id_when_gateway_initiation_fails(): void
    {
        $this->seedCart();
        $this->bindInventoryMock();

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->method('initiate')
            ->willThrowException(new \RuntimeException('Unknown payment provider [foo].'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $response = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(['payment_method' => 'foo']), [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'idem-ctl-gateway-fail',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('message', 'Unknown payment provider [foo].');
        $response->assertJsonPath('errors.payment', 'Unknown payment provider [foo].');

        $invoice = Invoice::where('idempotency_key', 'idem-ctl-gateway-fail')->firstOrFail();
        $response->assertJsonPath('errors.invoice_id', (int) $invoice->id);
    }

    public function test_checkout_returns_422_for_expired_cart(): void
    {
        $cart = $this->seedCart();
        $cart->forceFill(['expires_at' => now()->subDay()])->save();
        $this->bindInventoryMock();

        $response = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(), [
                'X-Tenant-ID' => $this->tenant->id,
                'Idempotency-Key' => 'idem-ctl-expired',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Cart has expired.');
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'idem-ctl-expired']);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    public function test_guest_cod_checkout_creates_owned_invoice_and_replays_without_duplicate_order(): void
    {
        $token = $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $this->tenant->id])->assertCreated()->json('data.token');
        $this->user = GuestShoppingSession::query()->firstOrFail()->user;
        $this->seedCart();
        $this->bindInventoryMock();
        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())->method('initiate')->with($this->isInstanceOf(Invoice::class), 'cod')->willReturn(new PaymentInitiationResult('pending'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);
        $headers = ['X-Tenant-ID' => $this->tenant->id, 'X-Guest-Token' => $token, 'Idempotency-Key' => 'guest-success'];
        $payload = $this->checkoutPayload(['payment_method' => 'cod']);
        $first = $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertCreated();
        $invoiceId = $first->json('data.invoice.id');
        $this->assertDatabaseHas('orders', ['user_id' => $this->user->id, 'is_guest_checkout' => 1]);
        app(StorefrontSettingsServiceInterface::class)->update(['maintenance_mode' => true, 'guest_checkout_enabled' => false], $this->tenant->id);

        $this->postJson('/api/user/v1/guest/checkout', $payload, $headers)->assertOk()->assertJsonPath('data.invoice.id', $invoiceId);
        $this->getJson('/api/user/v1/guest/invoices/'.$invoiceId, $headers)->assertOk();
        $this->postJson('/api/user/v1/guest/checkout', $payload, [...$headers, 'Idempotency-Key' => 'guest-paused'])
            ->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->postJson('/api/user/v1/guest/session', [], ['X-Tenant-ID' => $this->tenant->id])
            ->assertServiceUnavailable()->assertJsonPath('errors.code', 'storefront_maintenance');
        $this->assertDatabaseMissing('invoices', ['idempotency_key' => 'guest-paused']);
        $this->assertDatabaseCount('guest_shopping_sessions', 1);
        $this->assertSame(1, Invoice::where('idempotency_key', 'guest-success')->count());
    }

    protected function seedCart(): Cart
    {
        $product = Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'status' => ProductStatus::ACTIVE,
        ]);

        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenant->id,
            'is_active' => true,
        ]);

        $variant->update(['price' => '10.00']);
        $cart = Cart::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'currency_id' => 1,
            'subtotal' => '20.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '20.00',
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price' => '10.00',
            'line_total' => '20.00',
        ]);

        return $cart;
    }

    protected function bindInventoryMock(): void
    {
        $inventory = $this->createMock(InventoryServiceInterface::class);
        $inventory->method('getBalance')->willReturn(null);
        $inventory->method('reserve')->willReturn(new InventoryReservation);
        $this->app->instance(InventoryServiceInterface::class, $inventory);
    }

    protected function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '+1234567890',
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'state' => 'Cairo',
                'country' => 'EG',
                'postal_code' => '12345',
            ],
        ], $overrides);
    }
}
