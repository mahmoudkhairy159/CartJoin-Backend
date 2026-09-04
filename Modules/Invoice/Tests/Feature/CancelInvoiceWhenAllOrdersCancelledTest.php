<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Listeners\CancelInvoiceWhenAllOrdersCancelled;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Models\PaymentGateway;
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
    private function issueTwoOrderInvoice(): array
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

        $this->assertSame(InvoiceStatus::ISSUED, $invoice->status);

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
