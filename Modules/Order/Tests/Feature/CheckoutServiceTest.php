<?php

declare(strict_types=1);

namespace Modules\Order\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\CheckoutServiceInterface;
use Modules\Order\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Exceptions\CheckoutValidationException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout: checkout() now returns an Invoice (the
 * umbrella document for 1..N vendor-split orders), not an Order — every
 * assertion here that used to read directly off the returned model now
 * drills into `$invoice->orders->first()` for the (still N=1, single-vendor
 * cart) order-level detail. `Modules/Order/Tests/Feature/
 * MultiVendorCheckoutSplitsOrdersTest.php` covers the genuinely N>1 case.
 */
class CheckoutServiceTest extends TestCase
{
    use RefreshDatabase;

    protected int $tenantId;

    protected int $userId;

    protected Tenant $tenant;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
        $this->user = User::factory()->create();
        $this->userId = (int) $this->user->id;
    }

    // -----------------------------------------------------------------
    // Happy path: cart converts to invoice + order with correct totals
    // -----------------------------------------------------------------

    public function test_happy_path_checkout_creates_invoice_and_order_with_immutable_snapshot(): void
    {
        // Arrange: create an active cart with items
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 2, '10.00');

        $checkoutData = $this->validCheckoutData();

        // Bind mock inventory service that allows all reservations
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // Act
        $invoice = $checkoutService->checkout(
            $this->userId,
            $this->tenantId,
            'idem-key-unique-001',
            $checkoutData,
        );

        // Assert: invoice created, single-vendor cart -> exactly one order
        $this->assertInstanceOf(Invoice::class, $invoice);
        $this->assertCount(1, $invoice->orders);

        $order = $invoice->orders->first();
        $this->assertEquals(OrderStatus::PENDING, $order->status);
        $this->assertEquals(PaymentStatus::PENDING, $order->payment_status);
        $this->assertEquals(ShippingStatus::PENDING, $order->shipping_status);
        $this->assertSame($invoice->id, $order->invoice_id);
        $this->assertNotNull($order->placed_at);

        // Assert: order items snapshot created
        $this->assertCount(1, $order->items);
        $item = $order->items->first();
        $this->assertEquals((int) $variant->id, (int) $item->variant_id);
        $this->assertEquals(2, (int) $item->quantity);

        // Assert: address snapshots created
        $this->assertCount(2, $order->addresses);
        $types = $order->addresses->pluck('type')->toArray();
        $this->assertContains('shipping', $types);
        $this->assertContains('billing', $types);

        // Assert: invoice totals equal the sum of its (one) order's totals
        $this->assertSame((string) $order->grand_total, (string) $invoice->grand_total);
    }

    // -----------------------------------------------------------------
    // Idempotency: replay returns same invoice
    // -----------------------------------------------------------------

    public function test_idempotency_replay_returns_same_invoice(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '25.00');

        $checkoutData = $this->validCheckoutData();
        $idempotencyKey = 'idem-key-replay-test';

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // First call
        $invoice1 = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);
        $invoice1Id = (int) $invoice1->id;

        // Second call with same key
        $invoice2 = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);

        // Assert: same invoice returned
        $this->assertEquals($invoice1Id, (int) $invoice2->id);
        $this->assertEquals($idempotencyKey, $invoice2->idempotency_key);

        // Assert: no second invoice created (idempotency now lives on
        // Invoice, not Order — see 079's Implementation Status note)
        $invoiceCount = Invoice::where('tenant_id', $this->tenantId)
            ->where('user_id', $this->userId)
            ->where('idempotency_key', $idempotencyKey)
            ->count();
        $this->assertEquals(1, $invoiceCount);
    }

    // -----------------------------------------------------------------
    // Atomicity: insufficient stock aborts with no partial state
    // -----------------------------------------------------------------

    public function test_insufficient_stock_aborts_with_no_partial_state(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 100, '10.00');

        $checkoutData = $this->validCheckoutData();

        // Bind mock inventory service that throws InsufficientStockException
        $mockInventory = $this->createMock(InventoryServiceInterface::class);
        $mockInventory->method('reserve')
            ->willThrowException(new InsufficientStockException(
                (int) $variant->id,
                100,
                5,
            ));
        $this->app->bind(InventoryServiceInterface::class, fn () => $mockInventory);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // Act + Assert: should throw
        $this->expectException(InsufficientStockException::class);

        try {
            $checkoutService->checkout($this->userId, $this->tenantId, 'idem-stock-fail', $checkoutData);
        } finally {
            // Assert: no order row created (transaction rolled back)
            $orderCount = Order::where('tenant_id', $this->tenantId)
                ->where('user_id', $this->userId)
                ->count();
            $this->assertEquals(0, $orderCount);

            // Assert: no order items created
            $itemCount = OrderItem::count();
            $this->assertEquals(0, $itemCount);

            // Assert: no invoice created either
            $this->assertEquals(0, Invoice::where('tenant_id', $this->tenantId)->count());
        }
    }

    // -----------------------------------------------------------------
    // Immutable snapshot: totals never change
    // -----------------------------------------------------------------

    public function test_order_totals_are_immutable_after_creation(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 3, '15.00');

        $checkoutData = $this->validCheckoutData();
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);
        $invoice = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-immutability', $checkoutData);
        $order = $invoice->orders->first();

        $originalGrandTotal = (string) $order->grand_total;

        // The OrderService should never expose a totals mutation method.
        $this->assertFalse(
            method_exists($order, 'updateTotals'),
            'Order model must not expose a totals mutation method.',
        );

        // Re-fetch and verify unchanged
        $order->refresh();
        $this->assertEquals($originalGrandTotal, (string) $order->grand_total);
    }

    // -----------------------------------------------------------------
    // Payment degrade: invoice + order persist in pending status when
    // payment unbound
    // -----------------------------------------------------------------

    public function test_payment_unbound_creates_invoice_and_order_in_pending_status(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $checkoutData = $this->validCheckoutData();

        // Bind inventory but NOT payment
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        // Ensure PaymentInitiatorInterface is NOT bound (default in tests)
        $this->app->forgetInstance(PaymentInitiatorInterface::class);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // Act: the invoice + order are committed, then
        // FeatureUnavailableException is raised AFTER the transaction so the
        // caller is never told the checkout succeeded when no payment was
        // initiated (module doc §8 step 8). The exception must not roll the
        // invoice/order back.
        try {
            $checkoutService->checkout(
                $this->userId,
                $this->tenantId,
                'idem-pay-degrade',
                $checkoutData,
            );

            $this->fail('Expected FeatureUnavailableException when PaymentInitiatorInterface is unbound.');
        } catch (FeatureUnavailableException $e) {
            $this->assertSame('payment', $e->feature);
        }

        // Assert: invoice + order survived the exception (NOT rolled back)
        $this->assertDatabaseHas('invoices', [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'idempotency_key' => 'idem-pay-degrade',
        ]);

        $this->assertDatabaseHas('orders', [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'status' => OrderStatus::PENDING->value,
            'payment_status' => PaymentStatus::PENDING->value,
        ]);

        $invoice = Invoice::where('idempotency_key', 'idem-pay-degrade')->firstOrFail();
        $order = $invoice->orders->first();

        // Assert: items and addresses persisted too
        $this->assertCount(1, $order->items);
        $this->assertCount(2, $order->addresses);
    }

    public function test_payment_unbound_replay_returns_original_invoice_without_throwing(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $checkoutData = $this->validCheckoutData();

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->app->forgetInstance(PaymentInitiatorInterface::class);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // First call: creates the invoice + order, then signals payment
        // unavailability.
        try {
            $checkoutService->checkout($this->userId, $this->tenantId, 'idem-replay', $checkoutData);
        } catch (FeatureUnavailableException) {
            // expected
        }

        // Replay: returns the existing invoice without re-attempting
        // payment, so it must NOT raise — otherwise a client could never
        // retrieve the invoice its first request created.
        $replay = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-replay', $checkoutData);

        $this->assertInstanceOf(Invoice::class, $replay);
        $this->assertSame('idem-replay', $replay->idempotency_key);
        $this->assertEquals(OrderStatus::PENDING, $replay->orders->first()->status);
        $this->assertSame(1, Invoice::where('idempotency_key', 'idem-replay')->count());
    }

    // -----------------------------------------------------------------
    // Empty cart rejects
    // -----------------------------------------------------------------

    public function test_empty_cart_rejects_checkout(): void
    {
        $cart = Cart::create([
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'currency_id' => 1,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'grand_total' => 0,
            'expires_at' => now()->addDays(7),
        ]);

        $checkoutData = $this->validCheckoutData();
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $this->expectException(CheckoutValidationException::class);
        $this->expectExceptionMessage('Cart is empty.');

        $checkoutService->checkout($this->userId, $this->tenantId, 'idem-empty', $checkoutData);
    }

    // -----------------------------------------------------------------
    // Multi-vendor: still exercised here at the smoke-test level; the full
    // matrix lives in MultiVendorCheckoutSplitsOrdersTest.
    // -----------------------------------------------------------------

    public function test_two_vendor_cart_produces_two_orders_under_one_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant($this->tenantId, (int) $vendorA->id);
        $variantB = $this->createActiveVariant($this->tenantId, (int) $vendorB->id);

        $cart = Cart::create([
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'currency_id' => 1,
            'subtotal' => '0.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '0.00',
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenantId,
            'variant_id' => $variantA->id,
            'quantity' => 1,
            'unit_price' => '10.00',
            'line_total' => '10.00',
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $this->tenantId,
            'variant_id' => $variantB->id,
            'quantity' => 1,
            'unit_price' => '20.00',
            'line_total' => '20.00',
        ]);

        $checkoutData = $this->validCheckoutData();
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);
        $invoice = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-two-vendor', $checkoutData);

        $this->assertCount(2, $invoice->orders);

        $vendorIds = $invoice->orders->flatMap(fn (Order $order) => $order->items->pluck('vendor_id'))
            ->unique()
            ->values();
        $this->assertCount(2, $vendorIds);

        $sumGrandTotal = $invoice->orders->reduce(
            fn (string $carry, Order $order): string => bcadd($carry, (string) $order->grand_total, 2),
            '0.00',
        );
        $this->assertSame($sumGrandTotal, (string) $invoice->grand_total);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    protected function createActiveVariant(int $tenantId, ?int $vendorId = null): ProductVariant
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'vendor_id' => $vendorId,
        ]);

        return ProductVariant::factory()->create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'is_active' => true,
        ]);
    }

    protected function createCartWithItem(int $userId, int $tenantId, ProductVariant $variant, int $qty, string $unitPrice): Cart
    {
        $cart = Cart::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'currency_id' => 1,
            'subtotal' => '0.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '0.00',
            'expires_at' => now()->addDays(7),
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $tenantId,
            'variant_id' => $variant->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'line_total' => bcmul($unitPrice, (string) $qty, 2),
        ]);

        return $cart->load('items');
    }

    protected function validCheckoutData(): array
    {
        return [
            'shipping_method_id' => 1,
            'shipping_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '+1234567890',
                'address_line_1' => '123 Main St',
                'address_line_2' => '',
                'city' => 'Cairo',
                'state' => 'Cairo',
                'country' => 'EG',
                'postal_code' => '12345',
            ],
            'billing_address' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
                'phone' => '+1234567890',
                'address_line_1' => '123 Main St',
                'address_line_2' => '',
                'city' => 'Cairo',
                'state' => 'Cairo',
                'country' => 'EG',
                'postal_code' => '12345',
            ],
        ];
    }

    protected function mockInventoryService(): object
    {
        return new class implements InventoryServiceInterface
        {
            public function reserve(int $variantId, int $qty, Model $referenceable, int $tenantId, ?int $locationId = null): InventoryReservation
            {
                // Deliberately unsaved: CheckoutService discards this return
                // value, and persisting here would need a real
                // InventoryLocation to satisfy the NOT NULL
                // inventory_reservations.location_id — detail this double
                // exists precisely to avoid.
                return new InventoryReservation([
                    'tenant_id' => $tenantId,
                    'variant_id' => $variantId,
                    'quantity' => $qty,
                    'referenceable_type' => $referenceable->getMorphClass(),
                    'referenceable_id' => $referenceable->id,
                    'status' => InventoryReservationStatus::ACTIVE,
                ]);
            }

            public function releaseReservation(InventoryReservation|int $reservation): void {}

            public function confirmReservation(InventoryReservation $reservation): void {}

            public function getDefaultLocation(int $tenantId, ?int $locationId = null): InventoryLocation
            {
                return new InventoryLocation;
            }

            public function getOrCreateBalance(int $variantId, int $locationId, int $tenantId): InventoryBalance
            {
                return new InventoryBalance;
            }

            public function initBalance(Model $variant, ?int $locationId = null, ?int $tenantId = null): InventoryBalance
            {
                return new InventoryBalance;
            }

            public function getBalance(int $variantId, int $tenantId, ?int $locationId = null): ?InventoryBalance
            {
                return null;
            }

            public function getLowStockItems(int $tenantId): Collection
            {
                return collect();
            }

            public function restock(
                int $variantId,
                int $qty,
                Model $referenceable,
                int $tenantId,
                ?int $locationId = null,
                ?string $reason = null,
            ): void {}

            public function applyAdjustment(InventoryAdjustment $adjustment): void {}

            public function transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty, int $tenantId): void {}

            public function releaseExpiredReservations(): void {}
        };
    }
}
