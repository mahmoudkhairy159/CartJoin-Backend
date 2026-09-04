<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\DTOs\PaymentInitiationResult;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class OrderControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create();

        $this->order = Order::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'order_number' => '001-202601-00001',
            'status' => OrderStatus::PENDING,
            'currency_id' => 1,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'coupon_discount' => '0.00',
            'tax_total' => '10.00',
            'shipping_total' => '5.00',
            'grand_total' => '115.00',
            'payment_status' => PaymentStatus::PENDING,
            'shipping_status' => ShippingStatus::PENDING,
            'placed_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------
    // Unauthenticated requests return 401
    // -----------------------------------------------------------------

    // 079-multi-vendor-checkout: GET /api/user/v1/orders (and /{id}) were
    // removed — the buyer has no direct Order surface (REQ-079-008). See
    // Modules/Order/tests/Feature/UserOrderRoutesRemovedTest.php for the
    // route-removal assertion; the former
    // test_user_list_orders_requires_authentication and
    // test_user_cannot_see_other_users_orders tests were removed from here
    // since they exercised routes that no longer exist.

    public function test_tenant_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/tenant/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertUnauthorized();
    }

    public function test_admin_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/admin/v1/orders');

        $response->assertUnauthorized();
    }

    public function test_vendor_list_orders_requires_authentication(): void
    {
        $response = $this->getJson('/api/vendor/v1/orders', [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertUnauthorized();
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
                'address_line_1' => '123 Main St',
                'city' => 'Cairo',
                'country' => 'EG',
            ],
        ], [
            'X-Tenant-ID' => $this->tenant->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.idempotency_key', ['Idempotency-Key header is required.']);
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

    public function test_checkout_returns_201_with_invoice_and_payment_then_200_on_replay(): void
    {
        $this->seedCart();
        $this->bindInventoryMock();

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

        // Same key → replay: 200, same invoice, gateway NOT called again.
        $replay = $this->actingAs($this->user, 'user-api')
            ->postJson('/api/user/v1/checkout', $this->checkoutPayload(['payment_method' => 'cod']), $headers);

        $replay->assertStatus(200);
        $replay->assertJsonPath('statusCode', 200);
        $replay->assertJsonPath('data.invoice.id', $invoiceId);
        $this->assertSame(1, Invoice::where('idempotency_key', 'idem-ctl-201-then-200')->count());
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
