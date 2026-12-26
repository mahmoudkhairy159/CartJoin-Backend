<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\Coupon;
use Modules\Currency\App\Models\Currency;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\DTOs\GiftCardReservationResult;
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
use Modules\Invoice\Tests\Feature\Concerns\BuildsCheckoutReference;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Modules\PriceList\App\DTOs\PriceListPrice;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Tax\App\Contracts\TaxResolverInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrderData;
use Modules\Wallet\App\DTOs\Checkout\WalletAttachOrdersData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureData;
use Modules\Wallet\App\DTOs\Checkout\WalletCaptureResult;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletOrderTenderLeg;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewData;
use Modules\Wallet\App\DTOs\Checkout\WalletPreviewResult;
use Modules\Wallet\App\DTOs\Checkout\WalletReleaseData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationData;
use Modules\Wallet\App\DTOs\Checkout\WalletReservationResult;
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
    use BuildsCheckoutReference;
    use RefreshDatabase;

    protected int $tenantId;

    protected int $userId;

    protected Tenant $tenant;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['pricing.tenant_tax_mode' => 'exclusive']);
        $this->mock(ShippingEstimatorInterface::class)
            ->shouldReceive('estimate')->andReturn([['id' => 1, 'cost' => '0.00']]);

        $this->tenant = Tenant::factory()->create();
        $this->tenantId = (int) $this->tenant->id;
        $this->user = User::factory()->create(['tenant_id' => $this->tenantId]);
        $this->userId = (int) $this->user->id;
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
    }

    // -----------------------------------------------------------------
    // Happy path: cart converts to invoice + order with correct totals
    // -----------------------------------------------------------------

    public function test_cart_is_reloaded_inside_placement_after_an_intervening_expiry(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '10.00');
        $intervened = false;
        DB::listen(function ($query) use ($cart, &$intervened): void {
            if (! $intervened && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, '"invoices"')) {
                $intervened = true;
                DB::table('carts')->where('id', $cart->id)->update(['expires_at' => now()->subMinute()]);
            }
        });

        try {
            app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'expired-after-preflight', $this->validCheckoutData());
            self::fail('Preflight cart state cannot authorize a later placement.');
        } catch (CheckoutValidationException $exception) {
            self::assertTrue($intervened);
            self::assertArrayHasKey('cart', $exception->errors);
        }
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('orders', 0);
        self::assertCount(1, $cart->fresh()->items);
    }

    public function test_stale_shipping_selection_preserves_cart_and_does_not_issue_invoice(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 2, '10.00');
        try {
            app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'stale-shipping', $this->validCheckoutData(['shipping_method_id' => 99]));
            $this->fail('A stale delivery option must fail placement.');
        } catch (CheckoutValidationException $exception) {
            $this->assertSame(422, $exception->getCode());
            $this->assertArrayHasKey('shipping_method_id', $exception->errors);
        }
        $this->assertCount(1, $cart->fresh()->items);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_checkout_paid_item_basis_uses_frozen_tax_and_line_discount_not_legacy_line_total(): void
    {
        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId), 2, '50.00');
        $this->attachCoupon($cart, 'TAXABLE', '10.00');
        $this->mock(TaxResolverInterface::class)->shouldReceive('resolveRate')->andReturn('15.56');
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();
        $result = app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'paid-basis-tax-discount', $this->validCheckoutData());
        $order = $result->invoice->orders->first();
        self::assertSame(4, (int) $order->pricing_snapshot_version);
        self::assertSame('104.00', (string) $order->items->first()->line_total);
        self::assertSame('104.00', (string) $order->grand_total);
        $basis = app(PaidOrderItemBasisInterface::class)->forOrder($this->tenantId, (int) $order->id);
        self::assertSame('114.00', $basis->items[0]->lineGross);
        self::assertSame('104.00', $basis->items[0]->paidGross);
        self::assertSame('14.00', $basis->items[0]->taxAmount);
        self::assertSame('10.00', $basis->items[0]->couponDiscount);
        Payment::factory()->create(['tenant_id' => $this->tenantId,
            'order_id' => null, 'invoice_id' => $order->invoice_id, 'currency_id' => $order->currency_id,
            'amount' => '104.00', 'refunded_amount' => '0.00', 'provider' => PaymentGatewayProvider::COD,
            'status' => \Modules\Payment\App\Enums\PaymentStatus::PAID]);
        $preview = app(RefundServiceInterface::class)->preview($order,
            [['order_item_id' => $basis->items[0]->orderItemId, 'quantity' => 2]], '104.00');
        self::assertSame('104.00', $preview['total_refundable']);
        app(TenantContextInterface::class)->initialize($this->tenant,
            Surface::TENANT_ADMIN, Origin::UNIT_OF_WORK);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenantId]);
        $refunds = app(RefundServiceInterface::class)->initiate($order,
            [['order_item_id' => $basis->items[0]->orderItemId, 'quantity' => 2]], '104.00', $actor);
        $refundedLine = $refunds[0]->items()->firstOrFail();
        self::assertSame('14.00', (string) $refundedLine->tax_amount);
        self::assertSame('104.00', bcadd((string) $refundedLine->amount, (string) $refundedLine->tax_amount, 2));
    }

    public function test_checkout_rejects_a_changed_quote_for_the_same_method(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '10.00');
        $this->expectException(CheckoutValidationException::class);
        $this->expectExceptionCode(422);
        app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'quote-changed', $this->validCheckoutData(['quoted_shipping_cost' => '2.00']));
    }

    public function test_checkout_rejects_a_revised_coupon_amount_and_preserves_the_cart(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');
        $coupon = $this->attachCoupon($cart, 'REVIEW', '10.00');
        $data = $this->validCheckoutData();
        $quote = app(CartServiceInterface::class)->estimateShipping($cart, $data['shipping_address'])[0]['quote'];
        $this->assertSame('40.00', $quote['grand_total']);
        $coupon->update(['value' => '5.00']);

        try {
            app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'goods-quote-changed',
                $data + ['quote_revision' => $quote['revision']]);
            $this->fail('Checkout must request review of the revised payable total.');
        } catch (CheckoutValidationException $exception) {
            $this->assertArrayHasKey('quote_revision', $exception->errors);
        }
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('coupon_redemptions', 0);
        $this->assertSame('REVIEW', $cart->fresh()->coupon_code);
    }

    public function test_pilot_checkout_requires_confirmation_before_placing_an_order(): void
    {
        config(['invoice.require_quote_revision_tenants' => (string) $this->tenantId]);
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '10.00');
        $data = $this->validCheckoutData();
        $checkout = app(CheckoutServiceInterface::class);

        try {
            $checkout->checkout($this->userId, $this->tenantId, 'review-required', $data);
            self::fail('Checkout requires a confirmed revision for this tenant.');
        } catch (CheckoutValidationException $error) {
            self::assertSame(422, $error->getCode());
            self::assertArrayHasKey('quote_revision', $error->errors);
            self::assertSame('10.00', $error->quote['grand_total']);
            $revision = $error->quote['revision'];
        }

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('invoices', 0);
        self::assertCount(1, $cart->fresh()->items);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();
        $checkout = app(CheckoutServiceInterface::class);
        $data['quote_revision'] = $revision;
        try {
            $checkout->checkout($this->userId, $this->tenantId, 'review-required', $data);
            self::fail('A new review needs a new key.');
        } catch (CheckoutValidationException $e) {
            self::assertSame('idempotency_conflict', $e->errors['code']);
        }
        $first = $checkout->checkout($this->userId, $this->tenantId, 'reviewed', $data);
        $replay = $checkout->checkout($this->userId, $this->tenantId, 'reviewed', $data);
        self::assertTrue($first->created);
        self::assertFalse($replay->created);
        self::assertSame($first->invoice->id, $replay->invoice->id);
    }

    public function test_checkout_freezes_price_list_provenance_without_hashing_it(): void
    {
        config(['pricelist.priority_tenants' => '']);
        $currencyCode = (string) config('cart.default_currency', 'USD');
        $currency = Currency::query()->firstOrCreate(['code' => $currencyCode], [
            'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1,
        ]);
        $variant = $this->createActiveVariant($this->tenantId);
        $variant->product()->update(['published_at' => now()->subMinute()]);
        $cart = $this->createEmptyCart(['currency_id' => $currency->id]);
        $this->addLine($cart, $variant, 2, '10.00');
        $listId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $this->tenantId,
            'audience_type' => PriceListAudience::TENANT_WIDE->value,
            'name' => 'Staff auditable price',
            'currency_id' => $currency->id,
            'is_active' => 1,
            'revision' => 1,
        ]);
        $entryId = DB::table('price_list_items')->insertGetId([
            'price_list_id' => $listId, 'variant_id' => $variant->id, 'price' => '8.00', 'min_quantity' => 2,
        ]);
        $data = $this->validCheckoutData();
        $quote = app(CartServiceInterface::class)->estimateShipping($cart, $data['shipping_address'])[0]['quote'];
        self::assertSame('16.00', $quote['grand_total']);
        self::assertArrayNotHasKey('price_list_snapshot', $quote);

        // The list changed but the buyer still confirms the same price.
        DB::table('price_lists')->where('id', $listId)->update(['revision' => 2]);
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();
        $invoice = app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'list-audit',
            $data + ['quote_revision' => $quote['revision']])->invoice;

        $line = $invoice->orders->first()->items->first();
        $snapshot = $line->price_list_snapshot;
        self::assertSame('8.00', $line->unit_price);
        self::assertSame($listId, $snapshot['price_list_id']);
        self::assertSame($entryId, $snapshot['price_list_item_id']);
        self::assertSame(2, $snapshot['price_list_revision']);
        self::assertSame(PriceListPrice::LATEST_LIST, $snapshot['selection_rule']);
        self::assertSame('8.00', $snapshot['unit_amount']);
        self::assertSame($currencyCode, $snapshot['currency']);
        self::assertNotEmpty($snapshot['evaluated_at']);
        self::assertArrayNotHasKey('price_list_snapshot', $line->toArray());

        DB::table('price_lists')->where('id', $listId)->delete();
        self::assertSame($snapshot, $line->fresh()->price_list_snapshot);
    }

    public function test_quote_outage_is_retryable_and_preserves_cart(): void
    {
        $this->mock(ShippingEstimatorInterface::class)
            ->shouldReceive('estimate')->andThrow(new \RuntimeException('Quote service unavailable.'));
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '12.00');
        try {
            app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'outage', $this->validCheckoutData());
            $this->fail('Quote failure must abort placement.');
        } catch (CheckoutValidationException $exception) {
            $this->assertSame(503, $exception->getCode());
        }
        $this->assertCount(1, $cart->fresh()->items);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_happy_path_checkout_creates_invoice_and_order_with_immutable_snapshot(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 2, '10.00');

        $checkoutData = $this->validCheckoutData();

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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
        $this->mock(TaxResolverInterface::class)->shouldReceive('resolveRate')->andReturn('15.00');

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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
    // Allocation invariant: loyalty reduces payable totals while order and
    // invoice grand totals still reconcile with the cart's quoted grand total.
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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-loyalty-alloc', $this->validCheckoutData());

        $orders = $result->invoice->orders;
        $this->assertCount(2, $orders);

        $this->assertSame('30.00', $this->sum($orders, 'grand_total'));
        $this->assertSame('30.00', (string) $result->invoice->grand_total);
        $this->assertSame('0.00', $this->sum($orders, 'discount_total'));
        $this->assertSame('25.00', $this->sum($orders, 'loyalty_discount_total'));
        $this->assertSame('5.00', $this->sum($orders, 'payable_total'));
        $this->assertSame('5.00', $this->sum($orders, 'external_payment_due'));

        foreach ($orders as $order) {
            $this->assertGreaterThanOrEqual(0, bccomp((string) $order->payable_total, '0.00', 2));
            $this->assertSame(
                (string) $order->grand_total,
                bcsub((string) $order->subtotal, (string) $order->discount_total, 2),
            );
            $this->assertSame(
                (string) $order->payable_total,
                bcsub((string) $order->grand_total, (string) $order->loyalty_discount_total, 2),
            );
        }
    }

    public function test_restricted_coupon_only_reduces_eligible_vendor_order(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $variantA = $this->createActiveVariant($this->tenantId, (int) $vendorA->id);
        $variantB = $this->createActiveVariant($this->tenantId, (int) $vendorB->id);

        $cart = $this->createEmptyCart();
        $this->addLine($cart, $variantA, 1, '10.00');
        $this->addLine($cart, $variantB, 1, '20.00');
        $coupon = $this->attachCoupon($cart, 'VENDORA', '6.00');
        $coupon->products()->attach($variantA->product_id);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-coupon-alloc', $this->validCheckoutData());

        $orders = $result->invoice->orders->sortBy('subtotal')->values();

        $this->assertSame('6.00', (string) $orders[0]->coupon_discount);
        $this->assertSame('0.00', (string) $orders[1]->coupon_discount);
        $this->assertSame('4.00', (string) $orders[0]->grand_total);
        $this->assertSame('20.00', (string) $orders[1]->grand_total);
        $this->assertSame('6.00', (string) $orders[0]->items->first()->tenant_coupon_funding);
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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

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

    public function test_checkout_replay_survives_subscription_sales_restriction(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '25.00');

        $checkoutData = $this->validCheckoutData();
        $idempotencyKey = 'idem-key-replay-test';

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        // The gateway must be hit exactly once — a replay never re-initiates.
        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->expects($this->once())
            ->method('initiate')
            ->willReturn(new PaymentInitiationResult('awaiting_confirmation'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        $checkoutService = $this->app->make(CheckoutServiceInterface::class);

        $first = $checkoutService->checkout($this->userId, $this->tenantId, $idempotencyKey, $checkoutData);
        $this->assertTrue($first->created);

        $billing = app(SubscriptionServiceInterface::class);
        $plan = $billing->createPlan(['slug' => 'checkout-restriction', 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00', 'trial_days' => 0, 'grace_days' => 0, 'marketplace_enabled' => 1, 'is_test' => 1, 'is_active' => 1, 'is_published' => 1, 'en' => ['name' => 'Test'], 'ar' => ['name' => 'اختبار']]);
        $billing->enroll($this->tenantId, (int) $plan->id);
        self::assertFalse(app(EntitlementServiceInterface::class)->canStartSales($this->tenantId));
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

    public function test_restricted_checkout_explains_availability_without_disclosing_merchant_billing(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '25.00');
        $billing = app(SubscriptionServiceInterface::class);
        $plan = $billing->createPlan(['slug' => 'private-billing-test', 'version' => 1, 'billing_cycle' => 1, 'currency_code' => 'EGP', 'price' => '100.00', 'trial_days' => 0, 'grace_days' => 0, 'marketplace_enabled' => 1, 'is_test' => 1, 'is_active' => 1, 'is_published' => 1, 'en' => ['name' => 'Test'], 'ar' => ['name' => 'اختبار']]);
        $billing->enroll($this->tenantId, (int) $plan->id);
        try {
            app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'restricted-purchase-attempt', $this->validCheckoutData());
            self::fail('Restricted store accepted new exposure.');
        } catch (CheckoutValidationException $e) {
            self::assertSame(__('subscription::app.checkout-unavailable'), $e->errors['subscription']);
            self::assertStringNotContainsString('billing', $e->errors['subscription']);
        }
        self::assertSame(0, Invoice::count());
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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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
        $this->attachCoupon($cart, 'SAVE5', '5.00');
        $cart->forceFill([
            'subtotal' => '20.00',
            'discount_total' => '5.00',
            'grand_total' => '15.00',
            'expires_at' => now()->addHour(),
        ])->save();

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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
            'status' => OrderStatusCode::PENDING->value,
            'payment_status' => PaymentStatusCode::PENDING->value,
        ]);

        $order = $result->invoice->orders->first();
        $this->assertCount(1, $order->items);
        $this->assertCount(2, $order->addresses);
    }

    public function test_payment_unbound_replay_returns_original_invoice(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '50.00');

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        $initiator = $this->createMock(PaymentInitiatorInterface::class);
        $initiator->method('initiate')
            ->willThrowException(new \RuntimeException('No payment gateway is configured for this tenant.'));
        $this->app->instance(PaymentInitiatorInterface::class, $initiator);

        try {
            $this->app->make(CheckoutServiceInterface::class)
                ->checkout($this->userId, $this->tenantId, 'idem-gateway-fail', $this->validCheckoutData());

            $this->fail('Expected CheckoutPaymentException when the payment port throws.');
        } catch (CheckoutPaymentException $e) {
            $this->assertSame(__('invoice::app.checkout.payment-failed'), $e->getMessage());
            $this->assertSame('idem-gateway-fail', $e->invoice->idempotency_key);
        }

        // The invoice and its order survived — the gateway ran after commit.
        $this->assertDatabaseHas('invoices', ['idempotency_key' => 'idem-gateway-fail']);
        $this->assertSame(1, Order::where('tenant_id', $this->tenantId)->count());
    }

    // -----------------------------------------------------------------
    // Coupon redemption (once per checkout, re-validated)
    // -----------------------------------------------------------------

    public function test_first_order_coupon_is_applied_once_to_the_cart_and_invoice(): void
    {
        $vendorA = Vendor::factory()->create();
        $vendorB = Vendor::factory()->create();

        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '50.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '50.00');
        $coupon = $this->attachCoupon($cart, 'FIRST10', '10.00', ['first_order_only' => 1, 'usage_limit_global' => 1]);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();
        $applied = app(CartServiceInterface::class)->applyCoupon($cart, 'first10');
        $this->assertSame('90.00', $applied->grand_total);

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-coupon-redeem', $this->validCheckoutData());

        $this->assertCount(2, $result->invoice->orders);
        $this->assertSame('90.00', (string) $result->invoice->grand_total);
        $this->assertDatabaseCount('coupon_redemptions', 1);
        $this->assertDatabaseHas('coupon_redemptions', [
            'invoice_id' => $result->invoice->id,
            'order_id' => null,
            'coupon_id' => $coupon->id,
            'discount_amount' => '10.00',
        ]);

        $replay = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-coupon-redeem', $this->validCheckoutData());
        $this->assertSame($result->invoice->id, $replay->invoice->id);
        $this->assertSame(1, (int) $coupon->fresh()->used_count);
    }

    public function test_shipping_coupon_reduces_the_selected_rate_without_discounting_goods(): void
    {
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $this->createActiveVariant($this->tenantId), 1, '40.00');
        $coupon = $this->attachCoupon($cart, 'SHIP', '0.00', ['type' => 'free_shipping']);
        $this->mock(ShippingEstimatorInterface::class)->shouldReceive('estimate')
            ->andReturn([['id' => 1, 'cost' => '12.00']]);
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $data = $this->validCheckoutData();
        $shipping = app(CartServiceInterface::class)->estimateShipping($cart, $data['shipping_address'])[0]['quote'];
        $this->assertSame('12.00', $shipping['coupon_shipping_discount']);
        $this->assertSame('40.00', $shipping['grand_total']);

        $invoice = app(CheckoutServiceInterface::class)->checkout($this->userId, $this->tenantId, 'ship',
            $data + ['quote_revision' => $shipping['revision']])->invoice;
        $this->assertSame('40.00', (string) $invoice->grand_total);
        $this->assertSame('0.00', (string) $invoice->shipping_total);
        $this->assertSame('0.00', (string) $invoice->orders->first()->coupon_discount);
        $this->assertDatabaseHas('coupon_redemptions', [
            'invoice_id' => $invoice->id, 'coupon_id' => $coupon->id, 'shipping_discount_amount' => '12.00',
        ]);
    }

    public function test_refused_coupon_aborts_checkout_with_reason(): void
    {
        $variant = $this->createActiveVariant($this->tenantId);
        $cart = $this->createCartWithItem($this->userId, $this->tenantId, $variant, 1, '10.00');
        $this->attachCoupon($cart, 'EXPIRED1', '2.00', ['ends_at' => now()->subDay()]);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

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

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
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

    // -----------------------------------------------------------------
    // Tender allocation across vendor orders (Wallet / GiftCard / Loyalty)
    //
    // A cart-level authorisation is frozen into per-order legs at checkout,
    // proportional to each order's payable remainder, exact to the cent —
    // so refunds, cancellations, commission and settlement are right for
    // every vendor's order, not just the first. The producers are mocked;
    // their own split behaviour is covered in their modules.
    // -----------------------------------------------------------------

    public function test_wallet_hold_is_split_across_vendor_orders_by_payable_remainder(): void
    {
        [$orders, $wallet] = $this->twoVendorCheckoutWithWallet('30.00', 'idem-wallet-split');

        // Vendor A payable 10.00, vendor B 20.00 → a 30.00 hold covers both
        // in full; each order's external due drops to zero.
        $this->assertSame(['10.00', '20.00'], $orders->map(fn (Order $o): string => (string) $o->wallet_total)->all());
        $this->assertSame(['0.00', '0.00'], $orders->map(fn (Order $o): string => (string) $o->external_payment_due)->all());
        $this->assertSame('30.00', $this->sum($orders, 'wallet_total'));

        // The split command carried legs that satisfy the tender equation
        // and sum exactly to the hold.
        $legs = $wallet->capturedLegs;
        $this->assertCount(2, $legs);
        $legSum = '0.00';
        foreach ($legs as $leg) {
            $this->assertSame($leg->eligibleRemainder, bcadd($leg->walletAmount, $leg->externalAmount, 2));
            $legSum = bcadd($legSum, $leg->walletAmount, 2);
        }
        $this->assertSame('30.00', $legSum);
    }

    public function test_a_partial_wallet_hold_is_allocated_proportionally_with_exact_sum(): void
    {
        [$orders] = $this->twoVendorCheckoutWithWallet('9.00', 'idem-wallet-partial');

        // 9.00 across 10.00 / 20.00 by share: 3.00 / 6.00 — never 9.00 on
        // the first order and nothing on the second.
        $this->assertSame(['3.00', '6.00'], $orders->map(fn (Order $o): string => (string) $o->wallet_total)->all());
        $this->assertSame(['7.00', '14.00'], $orders->map(fn (Order $o): string => (string) $o->external_payment_due)->all());
        $this->assertSame('9.00', $this->sum($orders, 'wallet_total'));

        foreach ($orders as $order) {
            $this->assertSame(
                (string) $order->payable_total,
                bcadd((string) $order->wallet_total, (string) $order->external_payment_due, 2),
            );
        }
    }

    public function test_single_vendor_checkout_still_attaches_wallet_through_the_single_order_path(): void
    {
        $variant = $this->createActiveVariant($this->tenantId, (int) Vendor::factory()->create()->id);
        $cart = $this->createEmptyCart();
        $this->addLine($cart, $variant, 1, '25.00');

        $wallet = $this->createMock(WalletCheckoutInterface::class);
        $wallet->method('activeAdjustmentForCart')->willReturn('10.00');
        $wallet->expects($this->once())->method('attachOrder');
        $wallet->expects($this->never())->method('attachOrders');
        $this->app->instance(WalletCheckoutInterface::class, $wallet);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-wallet-single', $this->validCheckoutData());

        $order = $result->invoice->orders->first();
        $this->assertSame('10.00', (string) $order->wallet_total);
        $this->assertSame('15.00', (string) $order->external_payment_due);
    }

    public function test_gift_cards_are_reserved_per_vendor_order_from_the_cards_remaining_amounts(): void
    {
        [$vendorA, $vendorB] = [Vendor::factory()->create(), Vendor::factory()->create()];
        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '10.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '20.00');

        // One card with 12.00 requested against a 30.00 cart → 4.00 / 8.00.
        $giftCards = $this->createMock(GiftCardCheckoutInterface::class);
        $giftCards->method('cartApplications')->willReturn(collect([
            (object) ['gift_card_id' => 77, 'requested_amount' => '12.00', 'giftCard' => (object) ['public_id' => 'gc-77']],
        ]));
        $giftCards->method('previewCart')->willReturn([
            'applications' => [['public_id' => 'gc-77', 'amount' => '12.00']],
            'gift_card_total' => '12.00',
        ]);

        $reserveCalls = [];
        $giftCards->expects($this->exactly(2))->method('reserve')
            ->willReturnCallback(function (int $tenantId, int $currencyId, string $payableTotal, array $apps, string $key, ?int $cartId, ?int $orderId) use (&$reserveCalls): GiftCardReservationResult {
                $reserveCalls[] = ['payable' => $payableTotal, 'requested' => $apps[0]->requestedAmount, 'order_id' => $orderId];

                // The producer fills the order's share from the card.
                return new GiftCardReservationResult(
                    [(object) ['gift_card_id' => 77, 'amount' => $payableTotal]],
                    $payableTotal,
                    '0.00',
                );
            });
        $this->app->instance(GiftCardCheckoutInterface::class, $giftCards);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-giftcard-split', $this->validCheckoutData());

        $orders = $result->invoice->orders->sortBy('id')->values();
        $this->assertSame(['4.00', '8.00'], $orders->map(fn (Order $o): string => (string) $o->gift_card_total)->all());
        $this->assertSame(['6.00', '12.00'], $orders->map(fn (Order $o): string => (string) $o->external_payment_due)->all());
        $this->assertSame('12.00', $this->sum($orders, 'gift_card_total'));

        // Second order was offered only the card's REMAINING 8.00, not 12.00.
        $this->assertSame(['4.00', '8.00'], array_column($reserveCalls, 'payable'));
        $this->assertSame(['12.00', '8.00'], array_column($reserveCalls, 'requested'));
        $this->assertSame($orders->pluck('id')->map(fn ($id) => (int) $id)->all(), array_column($reserveCalls, 'order_id'));
    }

    public function test_reducing_gift_card_tender_requires_review_before_placement(): void
    {
        $cart = $this->createEmptyCart();
        $variant = $this->createActiveVariant($this->tenantId, (int) Vendor::factory()->create()->id);
        $this->addLine($cart, $variant, 1, '30.00');

        $giftCards = $this->createMock(GiftCardCheckoutInterface::class);
        $giftCards->method('cartApplications')->willReturn(collect([
            (object) ['gift_card_id' => 77, 'requested_amount' => '12.00', 'giftCard' => (object) ['public_id' => 'gc-77']],
        ]));
        $giftCards->method('previewCart')->willReturn([
            'applications' => [['public_id' => 'gc-77', 'amount' => '5.00']],
            'gift_card_total' => '5.00',
        ]);
        $giftCards->expects($this->once())->method('reserve')->willReturn(
            new GiftCardReservationResult([(object) ['gift_card_id' => 77, 'amount' => '5.00']], '5.00', '0.00'),
        );
        $giftCards->expects($this->never())->method('clearCartApplications');
        $this->app->instance(GiftCardCheckoutInterface::class, $giftCards);
        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());

        try {
            $this->app->make(CheckoutServiceInterface::class)->checkout(
                $this->userId, $this->tenantId, 'idem-giftcard-reprice',
                [...$this->validCheckoutData(), 'quoted_external_payment_due' => '18.00'],
            );
            $this->fail('A larger external charge requires customer review.');
        } catch (CheckoutValidationException $exception) {
            $this->assertArrayHasKey('external_payment_due', $exception->errors);
            $this->assertSame('25.00', $exception->quote['external_payment_due']);
        }

        $this->assertFalse(Invoice::query()->where('idempotency_key', 'idem-giftcard-reprice')->exists());
        $this->assertSame(1, $cart->items()->count());
    }

    public function test_loyalty_points_reservation_is_split_along_the_same_lines_as_the_loyalty_discount(): void
    {
        [$vendorA, $vendorB] = [Vendor::factory()->create(), Vendor::factory()->create()];
        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '10.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '20.00');

        // 3.00 of loyalty value on a 30.00 cart → 1.00 / 2.00 by pre-loyalty grand.
        $loyalty = $this->createMock(LoyaltyCheckoutInterface::class);
        $loyalty->method('activeAdjustmentForCart')->willReturn('3.00');
        $loyalty->expects($this->never())->method('attachOrder');
        $loyalty->expects($this->once())->method('attachOrders')
            ->with(
                $this->tenantId,
                $this->isType('int'),
                $this->callback(function (array $legs): bool {
                    return count($legs) === 2
                        && $legs[0]['value'] === '1.00'
                        && $legs[1]['value'] === '2.00'
                        && $legs[0]['order_id'] !== $legs[1]['order_id'];
                }),
            );
        $this->app->instance(LoyaltyCheckoutInterface::class, $loyalty);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-loyalty-split', $this->validCheckoutData());

        // The reserved value follows each order's loyalty tender.
        $orders = $result->invoice->orders->sortBy('id')->values();
        $this->assertSame(['0.00', '0.00'], $orders->map(fn (Order $o): string => (string) $o->discount_total)->all());
        $this->assertSame(['1.00', '2.00'], $orders->map(fn (Order $o): string => (string) $o->loyalty_discount_total)->all());
        $this->assertSame(['10.00', '20.00'], $orders->map(fn (Order $o): string => (string) $o->grand_total)->all());
        $this->assertSame(['9.00', '18.00'], $orders->map(fn (Order $o): string => (string) $o->payable_total)->all());
        $this->assertSame(['9.00', '18.00'], $orders->map(fn (Order $o): string => (string) $o->external_payment_due)->all());
    }

    public function test_gift_card_then_wallet_waterfall_leaves_each_order_with_its_true_external_due(): void
    {
        [$vendorA, $vendorB] = [Vendor::factory()->create(), Vendor::factory()->create()];
        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '10.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '20.00');

        // Gift card 6.00 → 2.00 / 4.00; remainders 8.00 / 16.00.
        $giftCards = $this->createMock(GiftCardCheckoutInterface::class);
        $giftCards->method('cartApplications')->willReturn(collect([
            (object) ['gift_card_id' => 5, 'requested_amount' => '6.00', 'giftCard' => (object) ['public_id' => 'gc-5']],
        ]));
        $giftCards->method('previewCart')->willReturn([
            'applications' => [['public_id' => 'gc-5', 'amount' => '6.00']],
            'gift_card_total' => '6.00',
        ]);
        $giftCards->method('reserve')->willReturnCallback(
            fn (int $t, int $c, string $payable): GiftCardReservationResult => new GiftCardReservationResult(
                [(object) ['gift_card_id' => 5, 'amount' => $payable]], $payable, '0.00',
            ),
        );
        $this->app->instance(GiftCardCheckoutInterface::class, $giftCards);

        // Wallet 12.00 across post-gift-card remainders 8.00 / 16.00 → 4.00 / 8.00.
        $wallet = $this->createMock(WalletCheckoutInterface::class);
        $wallet->method('activeAdjustmentForCart')->willReturn('12.00');
        $wallet->expects($this->once())->method('attachOrders');
        $this->app->instance(WalletCheckoutInterface::class, $wallet);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, 'idem-waterfall', $this->validCheckoutData());

        $orders = $result->invoice->orders->sortBy('id')->values();
        $this->assertSame(['2.00', '4.00'], $orders->map(fn (Order $o): string => (string) $o->gift_card_total)->all());
        $this->assertSame(['4.00', '8.00'], $orders->map(fn (Order $o): string => (string) $o->wallet_total)->all());
        $this->assertSame(['4.00', '8.00'], $orders->map(fn (Order $o): string => (string) $o->external_payment_due)->all());

        // payable = gift card + wallet + external, per order and in total.
        foreach ($orders as $order) {
            $this->assertSame(
                (string) $order->payable_total,
                bcadd(bcadd((string) $order->gift_card_total, (string) $order->wallet_total, 2), (string) $order->external_payment_due, 2),
            );
        }
        $this->assertSame('12.00', $this->sum($orders, 'external_payment_due'));
    }

    /**
     * @return array{0: Collection<int, Order>, 1: object}
     */
    protected function twoVendorCheckoutWithWallet(string $holdAmount, string $idempotencyKey): array
    {
        [$vendorA, $vendorB] = [Vendor::factory()->create(), Vendor::factory()->create()];
        $cart = $this->createEmptyCart();
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorA->id), 1, '10.00');
        $this->addLine($cart, $this->createActiveVariant($this->tenantId, (int) $vendorB->id), 1, '20.00');

        $wallet = new class($holdAmount) implements WalletCheckoutInterface
        {
            /** @var list<WalletOrderTenderLeg> */
            public array $capturedLegs = [];

            public function __construct(private readonly string $holdAmount) {}

            public function canFundOrder(int $tenantId, int $userId, int $orderId, int $currencyId, string $amount, bool $lock = false): bool
            {
                return true;
            }

            public function assertExpectedCartHold(int $tenantId, int $userId, int $currencyId, int $cartId, ?string $holdPublicId): void
            {
                throw new \LogicException('not used');
            }

            public function cartHoldSummary(int $tenantId, int $cartId): ?array
            {
                return ['amount' => $this->holdAmount, 'public_id' => 'test-hold'];
            }

            public function activeAdjustmentForCart(int $tenantId, int $cartId, ?int $userId = null, ?int $currencyId = null): string
            {
                return $this->holdAmount;
            }

            public function attachOrders(WalletAttachOrdersData $data): void
            {
                $this->capturedLegs = $data->legs;
            }

            public function attachOrder(WalletAttachOrderData $data): void
            {
                throw new \LogicException('attachOrder must not be used for a multi-vendor checkout.');
            }

            public function preview(WalletPreviewData $data): WalletPreviewResult
            {
                throw new \LogicException('not used');
            }

            public function reserve(WalletReservationData $data): WalletReservationResult
            {
                throw new \LogicException('not used');
            }

            public function release(WalletReleaseData $data): void {}

            public function capture(WalletCaptureData $data): WalletCaptureResult
            {
                throw new \LogicException('not used');
            }

            public function releaseOrder(WalletOrderReleaseData $data): void {}

            public function previewForUser(int $tenantId, int $userId, array $input): WalletPreviewResult
            {
                throw new \LogicException('not used');
            }

            public function applyForUser(int $tenantId, int $userId, string $idempotencyKey, array $input): WalletReservationResult
            {
                throw new \LogicException('not used');
            }

            public function removeForUser(int $tenantId, int $userId, string $idempotencyKey, ?string $holdPublicId = null): array
            {
                return [];
            }
        };
        $this->app->instance(WalletCheckoutInterface::class, $wallet);

        $this->app->instance(InventoryServiceInterface::class, $this->mockInventoryService());
        $this->bindPaymentInitiator();

        $result = $this->app->make(CheckoutServiceInterface::class)
            ->checkout($this->userId, $this->tenantId, $idempotencyKey, $this->validCheckoutData());

        return [$result->invoice->orders->sortBy('id')->values(), $wallet];
    }

    protected function sum(iterable $orders, string $column): string
    {
        $total = '0.00';
        foreach ($orders as $order) {
            $total = bcadd($total, (string) $order->{$column}, 2);
        }

        return $total;
    }

    protected function createActiveVariant(int $tenantId, ?int $vendorId = null): ProductVariant
    {
        if ($vendorId !== null) {
            TenantVendor::firstOrCreate(['tenant_id' => $tenantId, 'vendor_id' => $vendorId], ['status' => 2]);
        }
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE,
            'vendor_id' => $vendorId,
            'published_at' => now()->subMinute(),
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
        $variant->update(['price' => $unitPrice]);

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

    private function attachCoupon(Cart $cart, string $code, string $value, array $overrides = []): Coupon
    {
        $coupon = Coupon::query()->create($overrides + [
            'tenant_id' => $this->tenantId, 'code' => $code, 'type' => 'fixed', 'value' => $value,
            'is_active' => 1, 'is_stackable' => 1,
        ]);
        $cart->update(['coupon_id' => $coupon->id, 'coupon_code' => $code]);

        return $coupon;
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
        return array_merge($this->checkoutReference(), [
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
                // Deliberately NOT persisted: CheckoutService discards this
                // return value, and a row would need a real InventoryLocation
                // for the NOT NULL inventory_reservations.location_id.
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

            public function compensateConfirmedReservation(InventoryReservation $reservation, string $operationKey, ?int $quantity = null): int
            {
                return $quantity ?? $reservation->quantity;
            }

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
