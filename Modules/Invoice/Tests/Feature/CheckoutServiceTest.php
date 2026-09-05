<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponRedemptionResult;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\CouponRedemption;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\CheckoutResult;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Exceptions\CheckoutPaymentException;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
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
 * 079-multi-vendor-checkout: checkout() returns a CheckoutResult wrapping
 * the umbrella Invoice for 1..N vendor-split orders — every assertion here
 * drills into `$result->invoice->orders` for order-level detail.
 *
 * Payment is bound by the Payment module in the test app; tests that need
 * the "port unbound" path unset the binding explicitly, and tests that need
 * a deterministic gateway answer bind a mock initiator.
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
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 2, '10.00');

        $checkoutData = $this->validCheckoutData();

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $result = $checkoutService->checkout(
            $this->userId,
            $this->tenantId,
            'idem-key-unique-001',
            $checkoutData,
        );

        $this->assertInstanceOf(CheckoutResult::class, $result);
        $this->assertTrue($result->created);
        $this->assertFalse($result->paymentUnavailable);
        $this->assertInstanceOf(PaymentInitiationResult::class, $result->payment);

        $invoice = $result->invoice;
        $this->assertInstanceOf(Invoice::class, $invoice);
        $this->assertCount(1, $invoice->orders);

        $order = $invoice->orders->first();
        $this->assertEquals(OrderStatus::PENDING, $order->status);
        $this->assertEquals(PaymentStatus::PENDING, $order->payment_status);
        $this->assertEquals(ShippingStatus::PENDING, $order->shipping_status);
        $this->assertSame((int) $invoice->id, (int) $order->invoice_id);
        $this->assertNotNull($order->placed_at);

        $this->assertCount(1, $order->items);
        $item = $order->items->first();
        $this->assertEquals((int) $variant->id, (int) $item->variant_id);
        $this->assertEquals(2, (int) $item->quantity);

        $this->assertCount(2, $order->addresses);
        $types = $order->addresses->pluck('type')->toArray();
        $this->assertContains('shipping', $types);
        $this->assertContains('billing', $types);

        $this->assertSame((string) $order->grand_total, (string) $invoice->grand_total);
    }

    // -----------------------------------------------------------------
    // Tax: cart_items.tax_amount is PER-UNIT and must be multiplied by qty
    // -----------------------------------------------------------------

    public function test_tax_total_multiplies_per_unit_tax_by_quantity(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 3, '10.00', '1.50');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-tax-qty', $this->validCheckoutData());

        $order = $result->invoice->orders->first();

        // 3 units × 1.50 per-unit tax = 4.50 on the order...
        $this->assertSame('4.50', (string) $order->tax_total);
        $this->assertSame('30.00', (string) $order->subtotal);
        $this->assertSame('34.50', (string) $order->grand_total);
        $this->assertSame('4.50', (string) $result->invoice->tax_total);

        // ...while the order item keeps the PER-UNIT figure (Invoice/Refund
        // multiply by quantity themselves).
        $this->assertSame('1.50', (string) $order->items->first()->tax_amount);
    }

    // -----------------------------------------------------------------
    // Allocation invariant: SUM(order.grand_total) === cart grand_total
    // even when the loyalty adjustment exceeds one group's subtotal
    // -----------------------------------------------------------------

    public function test_loyalty_adjustment_larger_than_a_group_subtotal_still_sums_to_cart_grand_total(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant($this->tenantId, (int) $vendorA->id);
        $variantB = $this->createActiveVariant($this->tenantId, (int) $vendorB->id);

        $cart = $this->createEmptyCart();
        $this->addLine($cart, $variantA, 1, '10.00');
        $this->addLine($cart, $variantB, 1, '20.00');

        // Cart grand total is 30.00; a 25.00 loyalty adjustment is larger
        // than vendor A's entire 10.00 subtotal.
        $loyalty = $this->createMock(LoyaltyCheckoutInterface::class);
        $loyalty->method('activeAdjustmentForCart')->willReturn('25.00');
        $this->app->instance(LoyaltyCheckoutInterface::class, $loyalty);

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-loyalty-alloc', $this->validCheckoutData());

        $orders = $result->invoice->orders;
        $this->assertCount(2, $orders);

        $sumGrand = $orders->reduce(
            fn (string $carry, Order $order): string => bcadd($carry, (string) $order->grand_total, 2),
            '0.00',
        );
        $sumDiscount = $orders->reduce(
            fn (string $carry, Order $order): string => bcadd($carry, (string) $order->discount_total, 2),
            '0.00',
        );

        // 30.00 − 25.00 = 5.00, to the cent, across both orders.
        $this->assertSame('5.00', $sumGrand);
        $this->assertSame('25.00', $sumDiscount);
        $this->assertSame('5.00', (string) $result->invoice->grand_total);

        foreach ($orders as $order) {
            $this->assertGreaterThanOrEqual(0, bccomp((string) $order->grand_total, '0.00', 2));
            // No group is discounted below zero: grand = subtotal − discount.
            $this->assertSame(
                (string) $order->grand_total,
                bcsub((string) $order->subtotal, (string) $order->discount_total, 2),
            );
        }
    }

    public function test_coupon_discount_is_allocated_across_orders_not_hard_coded_to_zero(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant($this->tenantId, (int) $vendorA->id);
        $variantB = $this->createActiveVariant($this->tenantId, (int) $vendorB->id);

        $cart = $this->createEmptyCart(['coupon_discount' => '6.00']);
        $this->addLine($cart, $variantA, 1, '10.00');
        $this->addLine($cart, $variantB, 1, '20.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-coupon-alloc', $this->validCheckoutData());

        $orders = $result->invoice->orders->sortBy('subtotal')->values();

        $this->assertSame('2.00', (string) $orders[0]->coupon_discount);
        $this->assertSame('4.00', (string) $orders[1]->coupon_discount);
        $this->assertSame('8.00', (string) $orders[0]->grand_total);
        $this->assertSame('16.00', (string) $orders[1]->grand_total);
        $this->assertSame('24.00', (string) $result->invoice->grand_total);
    }

    // -----------------------------------------------------------------
    // Idempotency: replay returns same invoice, created = false
    // -----------------------------------------------------------------

    public function test_idempotency_replay_returns_same_invoice_with_created_false(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '25.00');

        $checkoutData = $this->validCheckoutData();
        $idempotencyKey = 'idem-key-replay-test';

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        // The gateway must be hit exactly once — a replay never re-initiates.
        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())
            ->method('initiate')
            ->willReturn(new PaymentInitiationResult('awaiting_confirmation'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $first = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);
        $this->assertTrue($first->created);

        $replay = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);

        $this->assertFalse($replay->created);
        $this->assertFalse($replay->paymentUnavailable);
        $this->assertEquals((int) $first->invoice->id, (int) $replay->invoice->id);
        $this->assertEquals($idempotencyKey, $replay->invoice->idempotency_key);
        $this->assertTrue($replay->invoice->relationLoaded('orders'));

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

        $mockInventory = $this->createMock(InventoryServiceInterface::class);
        $mockInventory->method('reserve')
            ->willThrowException(new InsufficientStockException(
                (int) $variant->id,
                100,
                5,
            ));
        $this->app->bind(InventoryServiceInterface::class, fn () => $mockInventory);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $this->expectException(InsufficientStockException::class);

        try {
            $checkoutService->checkout($this->userId, $this->tenantId, 'idem-stock-fail', $checkoutData);
        } finally {
            $this->assertEquals(0, Order::where('tenant_id', $this->tenantId)->where('user_id', $this->userId)->count());
            $this->assertEquals(0, OrderItem::count());
            $this->assertEquals(0, Invoice::where('tenant_id', $this->tenantId)->count());

            // The cart is untouched by the rolled-back transaction.
            $this->assertEquals(1, $cart->items()->count());
        }
    }

    // -----------------------------------------------------------------
    // Immutable snapshot: totals never change
    // -----------------------------------------------------------------

    public function test_order_totals_are_immutable_after_creation(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 3, '15.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-immutability', $this->validCheckoutData());
        $order = $result->invoice->orders->first();

        $originalGrandTotal = (string) $order->grand_total;

        $this->assertFalse(
            method_exists($order, 'updateTotals'),
            'Order model must not expose a totals mutation method.',
        );

        $order->refresh();
        $this->assertEquals($originalGrandTotal, (string) $order->grand_total);
    }

    // -----------------------------------------------------------------
    // Cart lifecycle
    // -----------------------------------------------------------------

    public function test_cart_is_cleared_after_successful_checkout(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 2, '10.00');
        $cart->forceFill([
            'coupon_code' => 'SAVE5',
            'coupon_discount' => '5.00',
            'subtotal' => '20.00',
            'discount_total' => '5.00',
            'grand_total' => '15.00',
            'expires_at' => now()->addHour(),
        ])->save();

        // The real Coupon module is bound; stand in for it so the stamped
        // code is accepted rather than refused as unknown.
        $redemptions = $this->createMock(CouponRedemptionServiceInterface::class);
        $redemptions->method('redeem')
            ->willReturn(CouponRedemptionResult::redeemed(new CouponRedemption, '5.00'));
        $this->app->instance(CouponRedemptionServiceInterface::class, $redemptions);

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-cart-clear', $this->validCheckoutData());

        $cart->refresh();

        $this->assertSame(0, $cart->items()->count());
        $this->assertNull($cart->coupon_id);
        $this->assertNull($cart->coupon_code);
        $this->assertSame('0.00', (string) $cart->coupon_discount);
        $this->assertSame('0.00', (string) $cart->subtotal);
        $this->assertSame('0.00', (string) $cart->discount_total);
        $this->assertSame('0.00', (string) $cart->grand_total);
        $this->assertTrue($cart->expires_at->greaterThan(now()->addHours(2)));
    }

    public function test_expired_cart_is_rejected(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '10.00');
        $cart->forceFill(['expires_at' => now()->subDay()])->save();

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $this->expectException(CheckoutValidationException::class);
        $this->expectExceptionMessage('Cart has expired.');

        try {
            $this->app->make(CheckoutServiceInterface::class)
                ->checkout($this->userId, $this->tenantId, 'idem-expired', $this->validCheckoutData());
        } finally {
            $this->assertEquals(0, Invoice::where('tenant_id', $this->tenantId)->count());
            $this->assertEquals(0, Order::where('tenant_id', $this->tenantId)->count());
        }
    }

    // -----------------------------------------------------------------
    // Payment: unbound port degrades; bound port receives payment_method;
    // gateway failure surfaces only after the invoice is committed
    // -----------------------------------------------------------------

    public function test_payment_unbound_creates_invoice_and_order_in_pending_status(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->unbindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-pay-degrade', $this->validCheckoutData());

        // Reported, not thrown: the invoice + orders are committed and the
        // controller maps this flag to 503.
        $this->assertTrue($result->created);
        $this->assertTrue($result->paymentUnavailable);
        $this->assertNull($result->payment);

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

        $order = $result->invoice->orders->first();
        $this->assertCount(1, $order->items);
        $this->assertCount(2, $order->addresses);
    }

    public function test_payment_unbound_replay_returns_original_invoice(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->unbindPaymentInitiator();

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $first = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-replay', $this->validCheckoutData());
        $this->assertTrue($first->paymentUnavailable);

        $replay = $checkoutService->checkout($this->userId, $this->tenantId, 'idem-replay', $this->validCheckoutData());

        $this->assertFalse($replay->created);
        $this->assertFalse($replay->paymentUnavailable);
        $this->assertNull($replay->payment);
        $this->assertSame('idem-replay', $replay->invoice->idempotency_key);
        $this->assertEquals(OrderStatus::PENDING, $replay->invoice->orders->first()->status);
        $this->assertSame(1, Invoice::where('idempotency_key', 'idem-replay')->count());
    }

    public function test_payment_method_is_passed_through_to_the_payment_port(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())
            ->method('initiate')
            ->with($this->isInstanceOf(Invoice::class), 'cod')
            ->willReturn(new PaymentInitiationResult('awaiting_confirmation', null, 'proof_required'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout(
                $this->userId,
                $this->tenantId,
                'idem-payment-method',
                $this->validCheckoutData(['payment_method' => 'cod']),
            );

        $this->assertSame('awaiting_confirmation', $result->payment?->status);
        $this->assertSame('proof_required', $result->payment?->gatewayReference);
    }

    public function test_payment_port_failure_surfaces_after_invoice_is_committed(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->method('initiate')
            ->willThrowException(new \RuntimeException('No payment gateway is configured for this tenant.'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        try {
            $this->app->make(CheckoutServiceInterface::class)
                ->checkout($this->userId, $this->tenantId, 'idem-gateway-fail', $this->validCheckoutData());

            $this->fail('Expected CheckoutPaymentException when the payment port throws.');
        } catch (CheckoutPaymentException $e) {
            $this->assertSame('No payment gateway is configured for this tenant.', $e->getMessage());
            $this->assertSame('idem-gateway-fail', $e->invoice->idempotency_key);
        }

        // The invoice and its order survived — the gateway ran after commit.
        $this->assertDatabaseHas('invoices', ['idempotency_key' => 'idem-gateway-fail']);
        $this->assertSame(1, Order::where('tenant_id', $this->tenantId)->count());
    }

    // -----------------------------------------------------------------
    // Coupon redemption (once per checkout, re-validated)
    // -----------------------------------------------------------------

    public function test_coupon_is_redeemed_once_against_the_first_order(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $cart = $this->createEmptyCart(['coupon_code' => 'SAVE10', 'coupon_discount' => '3.00']);
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '10.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '20.00');

        $redemptions = $this->createMock(CouponRedemptionServiceInterface::class);
        $redemptions->expects($this->once())
            ->method('redeem')
            ->with(
                'SAVE10',
                $this->callback(fn (CouponCartContext $ctx): bool => $ctx->tenantId === $this->tenantId
                    && $ctx->userId === $this->userId
                    && $ctx->subtotal === '30.00'
                    && count($ctx->productIds) === 2),
                $this->callback(fn ($orderId): bool => is_int($orderId) && $orderId > 0),
            )
            ->willReturn(CouponRedemptionResult::redeemed(new CouponRedemption, '3.00'));
        $this->app->instance(CouponRedemptionServiceInterface::class, $redemptions);

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-coupon-redeem', $this->validCheckoutData());

        $this->assertCount(2, $result->invoice->orders);
        $this->assertSame('27.00', (string) $result->invoice->grand_total);
    }

    public function test_refused_coupon_aborts_checkout_with_reason(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '10.00');
        $cart->forceFill(['coupon_code' => 'EXPIRED1', 'coupon_discount' => '2.00'])->save();

        $redemptions = $this->createMock(CouponRedemptionServiceInterface::class);
        $redemptions->method('redeem')
            ->willReturn(CouponRedemptionResult::refused(CouponRejectionReason::EXPIRED));
        $this->app->instance(CouponRedemptionServiceInterface::class, $redemptions);

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        try {
            $this->app->make(CheckoutServiceInterface::class)
                ->checkout($this->userId, $this->tenantId, 'idem-coupon-refused', $this->validCheckoutData());

            $this->fail('Expected CheckoutValidationException for a refused coupon.');
        } catch (CheckoutValidationException $e) {
            $this->assertSame(CouponRejectionReason::EXPIRED->value, $e->errors['reason_code']);
            $this->assertArrayHasKey('coupon_code', $e->errors);
        }

        // Everything rolled back — including the cart's lines.
        $this->assertEquals(0, Order::where('tenant_id', $this->tenantId)->count());
        $this->assertEquals(0, Invoice::where('tenant_id', $this->tenantId)->count());
        $this->assertEquals(1, $cart->items()->count());
    }

    // -----------------------------------------------------------------
    // Empty cart rejects
    // -----------------------------------------------------------------

    public function test_empty_cart_rejects_checkout(): void
    {
        $this->createEmptyCart();

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());

        $this->expectException(CheckoutValidationException::class);
        $this->expectExceptionMessage('Cart is empty.');

        $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-empty', $this->validCheckoutData());
    }

    // -----------------------------------------------------------------
    // Multi-vendor: two orders under one invoice, consecutive order numbers
    // -----------------------------------------------------------------

    public function test_two_vendor_cart_produces_two_orders_under_one_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '10.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '20.00');

        $this->app->bind(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-two-vendor', $this->validCheckoutData());
        $invoice = $result->invoice;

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

        // One tenant lock + one COUNT hands out consecutive sequence numbers.
        $prefix = str_pad((string) $this->tenantId, 3, '0', STR_PAD_LEFT).'-'.now()->format('Ym').'-';
        $numbers = $invoice->orders->pluck('order_number')->sort()->values()->all();
        $this->assertSame([$prefix.'00001', $prefix.'00002'], $numbers);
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

    protected function createEmptyCart(array $overrides = []): Cart
    {
        return Cart::create(array_merge([
            'tenant_id' => $this->tenantId,
            'user_id' => $this->userId,
            'currency_id' => 1,
            'subtotal' => '0.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'grand_total' => '0.00',
            'expires_at' => now()->addDays(7),
        ], $overrides));
    }

    protected function addLine(Cart $cart, ProductVariant $variant, int $qty, string $unitPrice, string $unitTax = '0.00'): CartItem
    {
        return CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $cart->tenant_id,
            'variant_id' => $variant->id,
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'tax_amount' => $unitTax,
            'line_total' => bcmul($unitPrice, (string) $qty, 2),
        ]);
    }

    protected function createCartWithItem(int $userId, int $tenantId, ProductVariant $variant, int $qty, string $unitPrice, string $unitTax = '0.00'): Cart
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

        $this->addLine($cart, $variant, $qty, $unitPrice, $unitTax);

        return $cart->load('items');
    }

    protected function validCheckoutData(array $overrides = []): array
    {
        return array_merge([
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
        ], $overrides);
    }

    /**
     * Bind a deterministic payment initiator so checkout never reaches a
     * real gateway in these tests.
     */
    protected function bindPaymentInitiator(string $status = 'requires_action'): void
    {
        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->method('initiate')
            ->willReturn(new PaymentInitiationResult($status, 'https://gateway.test/pay', 'ref-123'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);
    }

    /**
     * Remove the Payment module's binding entirely so the container throws
     * BindingResolutionException for the port ("051 not shipped" path).
     */
    protected function unbindPaymentInitiator(): void
    {
        unset($this->app[PaymentInitiatorInterface::class]);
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
