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
use Tests\TestCase;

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
    // Happy path: cart converts to order with correct totals
    // -----------------------------------------------------------------

    public function test_happy_path_checkout_creates_order_with_immutable_snapshot(): void
    {
        // Arrange: create an active cart with items
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 2, '10.00');

        $checkoutData = $this->validCheckoutData();

        // Bind mock inventory service that allows all reservations
        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // Act
        $order = $checkoutService->checkout(
            $this->userId,
            $this->tenantId,
            'idem-key-unique-001',
            $checkoutData,
        );

        // Assert: order created
        $this->assertInstanceOf(Order::class, $order);
        $this->assertEquals(OrderStatus::PENDING, $order->status);
        $this->assertEquals(PaymentStatus::PENDING, $order->payment_status);
        $this->assertEquals(ShippingStatus::PENDING, $order->shipping_status);
        $this->assertEquals('idem-key-unique-001', $order->idempotency_key);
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
    }

    // -----------------------------------------------------------------
    // Idempotency: replay returns same order
    // -----------------------------------------------------------------

    public function test_idempotency_replay_returns_same_order(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '25.00');

        $checkoutData = $this->validCheckoutData();
        $idempotencyKey = 'idem-key-replay-test';

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // First call
        $order1 = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);
        $order1Id = (int) $order1->id;

        // Second call with same key
        $order2 = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);

        // Assert: same order returned
        $this->assertEquals($order1Id, (int) $order2->id);
        $this->assertEquals($idempotencyKey, $order2->idempotency_key);

        // Assert: no second order created
        $orderCount = Order::where('tenant_id', $this->tenantId)
            ->where('user_id', $this->userId)
            ->where('idempotency_key', $idempotencyKey)
            ->count();
        $this->assertEquals(1, $orderCount);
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
        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);
        $order = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-immutability', $checkoutData);

        $originalGrandTotal = (string) $order->grand_total;

        // Simulate what a mutation attempt might look like
        // The OrderService should never expose such a method.
        // We verify by directly checking no method allows total mutation.
        $this->assertFalse(
            method_exists($order, 'updateTotals'),
            'Order model must not expose a totals mutation method.',
        );

        // Re-fetch and verify unchanged
        $order->refresh();
        $this->assertEquals($originalGrandTotal, (string) $order->grand_total);
    }

    // -----------------------------------------------------------------
    // Payment degrade: order persists in pending status when payment unbound
    // -----------------------------------------------------------------

    public function test_payment_unbound_creates_order_in_pending_status(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $checkoutData = $this->validCheckoutData();

        // Bind inventory but NOT payment
        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        // Ensure PaymentInitiatorInterface is NOT bound (default in tests)
        $this->app->forgetInstance(PaymentInitiatorInterface::class);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // Act: the order is committed, then FeatureUnavailableException is
        // raised AFTER the transaction so the caller is never told the
        // checkout succeeded when no payment was initiated (module doc §8
        // step 8). The exception must not roll the order back.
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

        // Assert: order survived the exception (NOT rolled back)
        $this->assertDatabaseHas('orders', [
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'idempotency_key' => 'idem-pay-degrade',
            'status' => OrderStatus::PENDING->value,
            'payment_status' => PaymentStatus::PENDING->value,
        ]);

        $order = Order::where('idempotency_key', 'idem-pay-degrade')->firstOrFail();

        // Assert: items and addresses persisted too
        $this->assertCount(1, $order->items);
        $this->assertCount(2, $order->addresses);
    }

    public function test_payment_unbound_replay_returns_original_order_without_throwing(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $checkoutData = $this->validCheckoutData();

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->app->forgetInstance(PaymentInitiatorInterface::class);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        // First call: creates the order, then signals payment unavailability.
        try {
            $checkoutService->checkout($this->userId, $this->tenantId, 'idem-replay', $checkoutData);
        } catch (FeatureUnavailableException) {
            // expected
        }

        // Replay: returns the existing order without re-attempting payment,
        // so it must NOT raise — otherwise a client could never retrieve the
        // order its first request created.
        $replay = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-replay', $checkoutData);

        $this->assertInstanceOf(Order::class, $replay);
        $this->assertSame('idem-replay', $replay->idempotency_key);
        $this->assertEquals(OrderStatus::PENDING, $replay->status);
        $this->assertSame(1, Order::where('idempotency_key', 'idem-replay')->count());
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
        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $this->expectException(CheckoutValidationException::class);
        $this->expectExceptionMessage('Cart is empty.');

        $checkoutService->checkout($this->userId, $this->tenantId, 'idem-empty', $checkoutData);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    protected function createActiveVariant(int $tenantId): ProductVariant
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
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
                return InventoryReservation::create([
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

            public function applyAdjustment(InventoryAdjustment $adjustment): void {}

            public function transfer(int $variantId, int $fromLocationId, int $toLocationId, int $qty, int $tenantId): void {}

            public function releaseExpiredReservations(): void {}
        };
    }
}
