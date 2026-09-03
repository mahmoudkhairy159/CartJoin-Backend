<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Tests\TestCase;

/**
 * T037 — an issued invoice's financial fields never change (REQ-078-006),
 * and cancel() is rejected once the invoice has moved past draft/issued
 * (REQ-078-007).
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

        $invoice = $this->invoices->issueForOrder($order->fresh());
        $this->assertSame(InvoiceStatus::PAID, $invoice->status);

        $this->expectException(InvalidInvoiceTransitionException::class);

        $this->invoices->cancel($invoice, 'customer requested');
    }

    public function test_cancelling_a_draft_or_issued_invoice_marks_it_cancelled_without_freeing_the_number(): void
    {
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->invoices->issueForOrder($order->fresh());

        // Force the row back to `issued` to exercise the still-cancellable
        // branch (issuance itself always lands on `paid` in this module).
        $invoice->forceFill(['status' => InvoiceStatus::ISSUED])->save();

        $originalNumber = $invoice->invoice_number;

        $cancelled = $this->invoices->cancel($invoice->fresh(), 'duplicate order');

        $this->assertSame(InvoiceStatus::CANCELLED, $cancelled->status);
        $this->assertSame($originalNumber, $cancelled->invoice_number);
    }

    public function test_totals_and_snapshots_are_not_exposed_for_mutation_by_the_cancel_path(): void
    {
        $order = $this->createPaidOrder('50.00');
        $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->invoices->issueForOrder($order->fresh());
        $invoice->forceFill(['status' => InvoiceStatus::ISSUED])->save();

        $originalGrandTotal = (string) $invoice->grand_total;

        $cancelled = $this->invoices->cancel($invoice->fresh(), 'test');

        $this->assertSame($originalGrandTotal, (string) $cancelled->grand_total);
    }
}
