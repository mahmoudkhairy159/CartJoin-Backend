<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout: one checkout produces N single-vendor orders
 * under one umbrella Invoice, funded by ONE payment linked via
 * payments.invoice_id (payments.order_id NULL). Refund must resolve that
 * shared payment for each sibling order, cap every order at its own
 * grand_total, and only flip the payment to REFUNDED once every sibling
 * has been refunded in full.
 */
class InvoicePaymentRefundTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);
    }

    public function test_unsettled_gift_card_cancellation_refunds_only_the_external_capture_once(): void
    {
        $order = $this->createOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $payment = $this->createPaidPayment($order, '30.00');
        $order->forceFill([
            'status' => OrderStatus::CANCELLED,
            'gift_card_total' => '20.00',
            'gift_card_settlement_error' => 'purchase_failed',
            'external_payment_due' => '30.00',
            'settlement_completed_at' => null,
            'internal_tenders_committed_at' => null,
        ])->save();

        $this->refunds->refundForCancellation($order);
        $this->refunds->refundForCancellation($order);
        $leg = Refund::query()->where('order_id', $order->id)->sole();
        self::assertSame((int) $payment->id, (int) $leg->payment_id);
        self::assertSame('30.00', $leg->amount);
        self::assertSame(RefundStatus::MANUAL_PENDING, $leg->status);
    }

    public function test_full_refund_of_one_order_on_invoice_payment_leaves_sibling_headroom_intact(): void
    {
        $orderA = $this->createOrder('60.00');
        $orderB = $this->createOrder('40.00', (int) $orderA->user_id);
        $itemsA = $this->createOrderItems($orderA, [['line_total' => '60.00']]);
        $itemsB = $this->createOrderItems($orderB, [['line_total' => '40.00']]);
        $payment = $this->createPaidInvoicePayment([$orderA, $orderB], '100.00');

        // Before the fix this threw RefundAmountExceededException(available:
        // 0.00) because the service only looked at payments.order_id.
        $refunds = $this->refunds->initiate(
            $orderA,
            $this->linePayload($itemsA),
            '60.00',
            $this->makeTenantAdmin(),
        );

        $this->assertCount(1, $refunds);
        $this->assertSame('60.00', (string) $refunds[0]->amount);
        $this->assertSame((int) $payment->id, (int) $refunds[0]->payment_id);
        $this->assertSame((int) $orderA->id, (int) $refunds[0]->order_id);

        // The shared payment now has 40.00 of headroom left — exactly B's
        // grand_total — and B can still be planned in full.
        $this->assertSame('40.00', $this->refunds->availableHeadroom($payment->fresh()));

        $preview = $this->refunds->preview($orderB, $this->linePayload($itemsB), '40.00');

        $this->assertSame('40.00', $preview['total_refundable']);
        $this->assertCount(1, $preview['legs']);
        $this->assertSame('40.00', $preview['legs'][0]['amount']);
        $this->assertSame((int) $payment->id, (int) $preview['legs'][0]['payment_id']);
    }

    public function test_refund_exceeding_order_grand_total_is_rejected_even_when_invoice_payment_is_larger(): void
    {
        // Lines deliberately sum above grand_total (60.00 + 10.00) so the
        // line-balance ceiling (70.00) and the payment ceiling (100.00) would
        // both allow 70.00 — only the per-order cap can reject it.
        $orderA = $this->createOrder('60.00');
        $orderB = $this->createOrder('40.00', (int) $orderA->user_id);
        $itemsA = $this->createOrderItems($orderA, [
            ['line_total' => '60.00'],
            ['line_total' => '10.00'],
        ]);
        $this->createOrderItems($orderB, [['line_total' => '40.00']]);
        $this->createPaidInvoicePayment([$orderA, $orderB], '100.00');

        $before = Refund::count();

        try {
            $this->refunds->initiate(
                $orderA,
                $this->linePayload($itemsA),
                '70.00',
                $this->makeTenantAdmin(),
            );

            $this->fail('Expected RefundAmountExceededException.');
        } catch (RefundAmountExceededException $e) {
            $this->assertSame('70.00', $e->requested);
            $this->assertSame('60.00', $e->available);
        }

        $this->assertSame($before, Refund::count());
    }

    public function test_pending_refund_reserves_the_orders_own_headroom(): void
    {
        $orderA = $this->createOrder('60.00');
        $orderB = $this->createOrder('40.00', (int) $orderA->user_id);
        $itemsA = $this->createOrderItems($orderA, [['line_total' => '60.00']]);
        $this->createOrderItems($orderB, [['line_total' => '40.00']]);
        $payment = $this->createPaidInvoicePayment([$orderA, $orderB], '100.00');
        $actor = $this->makeTenantAdmin();

        // COD is a manual gateway: the leg commits as manual_pending, which
        // reserves headroom but does NOT yet touch order_items.refunded_amount,
        // so the line balance still reads 60.00.
        $first = $this->refunds->initiate($orderA, $this->linePayload($itemsA), '50.00', $actor)[0];

        $this->assertSame(RefundStatus::MANUAL_PENDING, $first->fresh()->status);

        // Payment-level headroom alone (100 − 50 = 50.00) would let A take
        // another 20.00; the order-level ceiling (60 − 50 = 10.00) must win.
        try {
            $this->refunds->initiate($orderA->fresh(), $this->linePayload($itemsA), '20.00', $actor);

            $this->fail('Expected RefundAmountExceededException.');
        } catch (RefundAmountExceededException $e) {
            $this->assertSame('20.00', $e->requested);
            $this->assertSame('10.00', $e->available);
        }

        $this->assertSame(1, Refund::where('order_id', $orderA->id)->count());
        $this->assertSame('50.00', $this->refunds->availableHeadroom($payment->fresh()));

        // Exactly the remaining 10.00 is still allowed.
        $second = $this->refunds->initiate($orderA->fresh(), $this->linePayload($itemsA), '10.00', $actor);

        $this->assertCount(1, $second);
        $this->assertSame('10.00', (string) $second[0]->amount);
    }

    public function test_payment_becomes_refunded_only_after_every_sibling_order_is_fully_refunded(): void
    {
        $orderA = $this->createOrder('60.00');
        $orderB = $this->createOrder('40.00', (int) $orderA->user_id);
        $itemsA = $this->createOrderItems($orderA, [['line_total' => '60.00']]);
        $itemsB = $this->createOrderItems($orderB, [['line_total' => '40.00']]);
        $payment = $this->createPaidInvoicePayment([$orderA, $orderB], '100.00');
        $actor = $this->makeTenantAdmin();

        $refundA = $this->refunds->initiate($orderA, $this->linePayload($itemsA), '60.00', $actor)[0];
        $this->refunds->settle($refundA, $actor);

        // A is fully refunded, but the shared payment is only partially so.
        $payment->refresh();
        $this->assertSame('60.00', (string) $payment->refunded_amount);
        $this->assertSame(PaymentStatus::PARTIAL_REFUND, $payment->status);

        $refundB = $this->refunds->initiate($orderB, $this->linePayload($itemsB), '40.00', $actor)[0];
        $this->refunds->settle($refundB, $actor);

        // Succeeded total across BOTH siblings now equals payment.amount.
        $payment->refresh();
        $this->assertSame('100.00', (string) $payment->refunded_amount);
        $this->assertSame((string) $payment->amount, (string) $payment->refunded_amount);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->status);
        $this->assertNotNull($payment->refunded_at);

        $this->assertSame('0.00', $this->refunds->availableHeadroom($payment));
    }

    public function test_legacy_order_linked_payment_path_still_allocates_and_syncs(): void
    {
        // Pre-079 shape: payments.order_id set, no invoice at all.
        $order = $this->createOrder('50.00');
        $items = $this->createOrderItems($order, [['line_total' => '50.00']]);
        $payment = $this->createPaidPayment($order, '50.00', PaymentGatewayProvider::COD);
        $actor = $this->makeTenantAdmin();

        $this->assertNull($order->invoice_id);

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '50.00', $actor)[0];

        $this->assertSame((int) $payment->id, (int) $refund->payment_id);

        $this->refunds->settle($refund, $actor);

        $payment->refresh();
        $this->assertSame('50.00', (string) $payment->refunded_amount);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->status);
    }

    public function test_sibling_orders_do_not_see_each_others_order_linked_payments(): void
    {
        // An order on an invoice that ALSO has a legacy order_id payment of its
        // own: the sibling must not be able to allocate against it.
        $orderA = $this->createOrder('60.00');
        $orderB = $this->createOrder('40.00', (int) $orderA->user_id);
        $this->createOrderItems($orderA, [['line_total' => '60.00']]);
        $itemsB = $this->createOrderItems($orderB, [['line_total' => '40.00']]);
        $invoicePayment = $this->createPaidInvoicePayment([$orderA, $orderB], '100.00');
        $ownPaymentA = $this->createPaidPayment($orderA, '25.00', PaymentGatewayProvider::BANK_TRANSFER);

        $preview = $this->refunds->preview($orderB, $this->linePayload($itemsB), '40.00');

        $paymentIds = array_map(static fn (array $leg): int => (int) $leg['payment_id'], $preview['legs']);

        $this->assertContains((int) $invoicePayment->id, $paymentIds);
        $this->assertNotContains((int) $ownPaymentA->id, $paymentIds);
    }
}
