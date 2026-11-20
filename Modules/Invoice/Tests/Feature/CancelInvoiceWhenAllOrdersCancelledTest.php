<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\App\Listeners\CancelInvoiceWhenAllOrdersCancelled;
use Modules\Invoice\App\Listeners\MarkInvoicePaidOnPaymentSucceeded;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout: the failure side of invoice/order state
 * consistency. Once every child order of an unpaid (DRAFT/ISSUED) invoice
 * is cancelled, the invoice is cancelled too and can no longer accept a
 * payment attempt. A PAID invoice is never cancelled by this path (credit
 * notes cover refunds).
 */
class CancelInvoiceWhenAllOrdersCancelledTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::CUSTOMER, Origin::UNIT_OF_WORK);
        $this->invoices = app(InvoiceServiceInterface::class);
    }

    public function test_listener_is_registered_for_order_cancelled(): void
    {
        Event::fake();

        Event::assertListening(OrderCancelled::class, CancelInvoiceWhenAllOrdersCancelled::class);
    }

    public function test_invoice_stays_issued_while_a_sibling_order_is_still_live(): void
    {
        [$invoice, $orderA, $orderB] = $this->issueTwoOrderInvoice();

        $this->cancelOrder($orderA, 'buyer changed mind');

        $this->assertSame(InvoiceStatus::ISSUED, $invoice->fresh()->status);
        $this->assertSame(OrderStatus::PENDING, $orderB->fresh()->status);
    }

    public function test_cancelling_every_child_order_cancels_an_issued_invoice_and_initiate_then_refuses(): void
    {
        [$invoice, $orderA, $orderB] = $this->issueTwoOrderInvoice();

        $this->cancelOrder($orderA, 'payment failed');
        $this->cancelOrder($orderB, 'payment failed');

        $this->assertSame(InvoiceStatus::CANCELLED, $invoice->fresh()->status);

        // The number is never freed by cancellation.
        $this->assertSame($invoice->invoice_number, $invoice->fresh()->invoice_number);

        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cancelled');

        app(PaymentServiceInterface::class)->initiate($invoice->fresh());
    }

    public function test_initiate_refuses_when_every_child_order_is_cancelled_even_if_the_invoice_row_lags(): void
    {
        [$invoice, $orderA, $orderB] = $this->issueTwoOrderInvoice();

        // Orders cancelled but the (queued) invoice cancellation has not
        // landed yet — initiate() must still refuse.
        $orderA->forceFill(['status' => OrderStatus::CANCELLED->value])->save();
        $orderB->forceFill(['status' => OrderStatus::CANCELLED->value])->save();
        $this->assertSame(InvoiceStatus::ISSUED, $invoice->fresh()->status);

        PaymentGateway::factory()->cod()->create([
            'tenant_id' => $this->tenantId,
            'is_active' => true,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no open order');

        app(PaymentServiceInterface::class)->initiate($invoice->fresh());
    }

    public function test_a_second_delivery_after_cancellation_is_an_idempotent_noop(): void
    {
        [$invoice, $orderA, $orderB] = $this->issueTwoOrderInvoice();

        $this->cancelOrder($orderA, 'x');
        $this->cancelOrder($orderB, 'x');
        $this->assertSame(InvoiceStatus::CANCELLED, $invoice->fresh()->status);

        // Redelivery of the last event — no exception, still cancelled.
        app(CancelInvoiceWhenAllOrdersCancelled::class)->handle(new OrderCancelled($orderB->fresh(), 'x'));

        $this->assertSame(InvoiceStatus::CANCELLED, $invoice->fresh()->status);
    }

    public static function couponCancellationOrders(): array
    {
        return ['first order first' => [false], 'first order last' => [true]];
    }

    #[DataProvider('couponCancellationOrders')]
    public function test_invoice_coupon_reserves_once_and_releases_after_both_orders_cancel(bool $reverse): void
    {
        [$invoice, $orderA, $orderB] = $this->issueTwoOrderInvoice();
        $coupon = $this->createLimitedCoupon();
        $service = app(CouponRedemptionServiceInterface::class);

        $claim = $service->reserveForInvoice(
            $this->tenantId, (int) $invoice->user_id, (int) $invoice->id,
            CouponDiscountResult::eligible((int) $coupon->id, $coupon->code, CouponType::FIXED, '5.00'),
            (int) $invoice->currency_id,
        );
        $replay = $service->reserveForInvoice(
            $this->tenantId, (int) $invoice->user_id, (int) $invoice->id,
            CouponDiscountResult::eligible((int) $coupon->id, $coupon->code, CouponType::FIXED, '4.00'),
            (int) $invoice->currency_id,
        );

        $this->assertTrue($claim->redeemed);
        $this->assertNull($claim->redemption->order_id);
        $this->assertSame($claim->redemption->id, $replay->redemption->id);
        $this->assertSame('5.00', $replay->discountAmount);
        $this->assertSame(1, (int) $coupon->refresh()->used_count);

        [$first, $last] = $reverse ? [$orderB, $orderA] : [$orderA, $orderB];
        $this->cancelOrder($first, 'one cancelled');
        $this->assertSame(CouponRedemptionStatus::PENDING->value, $claim->redemption->refresh()->status);

        $this->cancelOrder($last, 'all cancelled');
        $service->reconcileForInvoice($this->tenantId, (int) $invoice->id);
        $this->assertSame(CouponRedemptionStatus::RELEASED->value, $claim->redemption->refresh()->status);
        $this->assertSame(0, (int) $coupon->refresh()->used_count);
    }

    public function test_explicit_void_rejects_open_child_orders_without_releasing_their_coupon(): void
    {
        [$invoice] = $this->issueTwoOrderInvoice();
        $coupon = $this->createLimitedCoupon();
        $service = app(CouponRedemptionServiceInterface::class);
        $claim = $service->reserveForInvoice(
            $this->tenantId, (int) $invoice->user_id, (int) $invoice->id,
            CouponDiscountResult::eligible((int) $coupon->id, $coupon->code, CouponType::FIXED, '5.00'),
            (int) $invoice->currency_id,
        );
        $payment = Payment::create([
            'tenant_id' => $this->tenantId,
            'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => (string) $invoice->grand_total,
            'currency_id' => $invoice->currency_id,
            'status' => PaymentStatus::AWAITING_CONFIRMATION,
        ]);

        try {
            $this->invoices->cancel($invoice, 'staff cancelled');
            $this->fail('An invoice with open orders cannot be voided.');
        } catch (InvalidInvoiceTransitionException) {
            $this->assertSame(InvoiceStatus::ISSUED, $invoice->fresh()->status);
            $this->assertSame(CouponRedemptionStatus::PENDING->value, $claim->redemption->refresh()->status);
            $this->assertSame(PaymentStatus::AWAITING_CONFIRMATION, $payment->fresh()->status);
        }
    }

    public function test_first_purchase_reservation_rejects_a_purchase_paid_after_the_quote(): void
    {
        [$invoice] = $this->issueTwoOrderInvoice();
        $coupon = $this->createLimitedCoupon();
        $coupon->update(['first_order_only' => 1]);
        $quote = CouponDiscountResult::eligible((int) $coupon->id, $coupon->code, CouponType::FIXED, '5.00');

        $this->createPaidOrder('12.00', (int) $invoice->user_id);

        $result = app(CouponRedemptionServiceInterface::class)->reserveForInvoice(
            $this->tenantId, (int) $invoice->user_id, (int) $invoice->id,
            $quote, (int) $invoice->currency_id,
        );

        $this->assertFalse($result->redeemed);
        $this->assertSame(CouponRejectionReason::FIRST_ORDER_ONLY, $result->reason);
        $this->assertSame(0, (int) $coupon->refresh()->used_count);
    }

    public static function beneficiaryPaymentCases(): array
    {
        return [
            'merchandise beneficiary cancelled' => [CouponType::FIXED, '5.00', '0.00', true],
            'shipping beneficiary cancelled' => [CouponType::FREE_SHIPPING, '0.00', '5.00', true],
            'shipping beneficiary paid' => [CouponType::FREE_SHIPPING, '0.00', '5.00', false],
        ];
    }

    #[DataProvider('beneficiaryPaymentCases')]
    public function test_invoice_payment_only_consumes_coupon_usage_for_paid_beneficiaries(
        CouponType $type, string $goodsDiscount, string $shippingDiscount, bool $cancelBeneficiary,
    ): void {
        $coupon = $this->createLimitedCoupon();
        $coupon->update(['type' => $type->value]);
        [$invoice, $beneficiary, $otherOrder] = $this->issueTwoOrderInvoice(finalize: false);
        $beneficiary->update([
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'coupon_discount' => $goodsDiscount,
            'coupon_shipping_discount' => $shippingDiscount,
        ]);
        $claim = app(CouponRedemptionServiceInterface::class)->reserveForInvoice(
            $this->tenantId, (int) $invoice->user_id, (int) $invoice->id,
            CouponDiscountResult::eligible((int) $coupon->id, $coupon->code, $type, $goodsDiscount, $shippingDiscount),
            (int) $invoice->currency_id,
        );
        $this->assertTrue($claim->redeemed);

        if ($cancelBeneficiary) {
            $this->cancelOrder($beneficiary, 'buyer cancelled the discounted order');
        }

        $payment = Payment::create([
            'tenant_id' => $this->tenantId,
            'invoice_id' => $invoice->id,
            'provider' => PaymentGatewayProvider::COD,
            'amount' => $cancelBeneficiary ? $otherOrder->grand_total : $invoice->grand_total,
            'currency_id' => $invoice->currency_id,
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
        ]);
        $listener = app(MarkInvoicePaidOnPaymentSucceeded::class);
        $listener->handle(new PaymentSucceeded($payment));
        $listener->handle(new PaymentSucceeded($payment));

        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PAID, $otherOrder->fresh()->payment_status);
        $this->assertSame(
            $cancelBeneficiary ? CouponRedemptionStatus::RELEASED->value : CouponRedemptionStatus::CONFIRMED->value,
            $claim->redemption->refresh()->status,
        );
        $this->assertSame($cancelBeneficiary ? 0 : 1, (int) $coupon->refresh()->used_count);
    }

    private function createLimitedCoupon(): Coupon
    {
        return Coupon::create([
            'tenant_id' => $this->tenantId,
            'code' => 'INVOICE5',
            'type' => CouponType::FIXED->value,
            'value' => '5.00',
            'usage_limit_global' => 1,
            'is_active' => 1,
        ]);
    }

    public function test_a_paid_invoice_is_left_untouched_when_its_orders_are_cancelled(): void
    {
        [$invoice, $orderA, $orderB] = $this->issueTwoOrderInvoice();
        $invoice->forceFill(['status' => InvoiceStatus::PAID, 'paid_at' => now()])->save();

        $this->cancelOrder($orderA, 'refund after payment');
        $this->cancelOrder($orderB, 'refund after payment');

        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);
    }

    public function test_an_order_without_an_invoice_is_ignored(): void
    {
        $order = $this->createPaidOrder('20.00');
        $this->assertNull($order->invoice_id);

        $this->cancelOrder($order, 'no invoice');

        $this->assertSame(0, Invoice::count());
    }

    /**
     * @return array{0: Invoice, 1: Order, 2: Order}
     */
    private function issueTwoOrderInvoice(bool $finalize = true): array
    {
        $orderA = $this->createPaidOrder('30.00');
        $orderA->forceFill([
            'status' => OrderStatus::PENDING->value,
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ])->save();
        $this->createOrderItems($orderA, [['line_total' => '30.00']]);

        $orderB = $this->createPaidOrder('45.00', (int) $orderA->user_id);
        $orderB->forceFill([
            'status' => OrderStatus::PENDING->value,
            'payment_status' => OrderPaymentStatus::PENDING->value,
        ])->save();
        $this->createOrderItems($orderB, [['line_total' => '45.00']]);

        $invoice = $this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-cancel-'.uniqid(),
        );
        if ($finalize) {
            $invoice = $this->invoices->finalize($invoice);
        }

        $this->assertSame($finalize ? InvoiceStatus::ISSUED : InvoiceStatus::DRAFT, $invoice->status);

        return [$invoice, $orderA->fresh(), $orderB->fresh()];
    }

    /**
     * Mark the order cancelled the way OrderService does and deliver the
     * after-commit event directly to the listener (the queue is sync in
     * the test env, but invoking the listener explicitly keeps this test
     * independent of OrderService's own cancellation preconditions).
     */
    private function cancelOrder(Order $order, string $reason): void
    {
        $order->forceFill(['status' => OrderStatus::CANCELLED->value])->save();

        app(CancelInvoiceWhenAllOrdersCancelled::class)->handle(new OrderCancelled($order->fresh(), $reason));
    }
}
