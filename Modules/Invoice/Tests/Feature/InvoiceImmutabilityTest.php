<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Tests\TestCase;

/**
 * An issued invoice's financial fields never change (REQ-079-006), and
 * cancel() is rejected once the invoice has moved past draft/issued
 * (REQ-079-007).
 *
 * 079-multi-vendor-checkout: issuance now happens at checkout time and
 * starts at `ISSUED` (unpaid), not `PAID` — an invoice is only cancellable
 * before payment. These tests were updated accordingly (078's version
 * issued straight to `PAID`, so "cancel rejected" needed no separate paid
 * step; that is no longer true).
 */
class InvoiceImmutabilityTest extends TestCase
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

    public function test_cancel_is_rejected_once_the_invoice_is_paid(): void
    {
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);

        $invoice = $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-immut-001'));
        $this->assertSame(InvoiceStatus::ISSUED, $invoice->status);

        // Simulate what MarkInvoicePaidOnPaymentSucceeded would do on
        // payment capture — this test only cares about cancel()'s own
        // guard, not the listener.
        $invoice->forceFill(['status' => InvoiceStatus::PAID])->save();

        $this->expectException(InvalidInvoiceTransitionException::class);

        $this->invoices->cancel($invoice->fresh(), 'customer requested');
    }

    public function test_cancelling_an_issued_unpaid_invoice_marks_it_cancelled_without_freeing_the_number(): void
    {
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-immut-002'));

        $this->assertSame(InvoiceStatus::ISSUED, $invoice->status);
        $originalNumber = $invoice->invoice_number;
        $order->forceFill(['status' => OrderStatus::CANCELLED])->save();

        $cancelled = $this->invoices->cancel($invoice->fresh(), 'duplicate order');

        $this->assertSame(InvoiceStatus::CANCELLED, $cancelled->status);
        $this->assertSame($originalNumber, $cancelled->invoice_number);
    }

    public function test_totals_and_snapshots_are_not_exposed_for_mutation_by_the_cancel_path(): void
    {
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-immut-003'));

        $originalGrandTotal = (string) $invoice->grand_total;
        $order->forceFill(['status' => OrderStatus::CANCELLED])->save();

        $cancelled = $this->invoices->cancel($invoice->fresh(), 'test');

        $this->assertSame($originalGrandTotal, (string) $cancelled->grand_total);
    }
}
