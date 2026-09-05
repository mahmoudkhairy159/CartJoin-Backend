<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Order\App\Enums\OrderStatus;
use Tests\TestCase;

/**
 * 079-multi-vendor-checkout, REQ-079-012: cancelling/refunding one order on
 * a shared multi-order invoice does not affect sibling orders or their
 * portion of the invoice, and produces exactly one credit note for the
 * refunded order's amount — reusing 078's existing
 * one-credit-note-per-settled-refund mechanism unchanged.
 */
class PartialOrderCancellationCreditNoteTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    private CreditNoteServiceInterface $creditNotes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
        $this->creditNotes = app(CreditNoteServiceInterface::class);
    }

    public function test_cancelling_and_refunding_one_order_leaves_the_sibling_order_and_invoice_portion_untouched(): void
    {
        // Two orders, one shared invoice — mirrors what CheckoutService
        // produces for a 2-vendor cart.
        $orderA = $this->createPaidOrder('60.00');
        [$itemA] = $this->createOrderItems($orderA, [
            ['line_total' => '60.00', 'vendor_id' => 1],
        ]);

        $orderB = $this->createPaidOrder('40.00', (int) $orderA->user_id);
        [$itemB] = $this->createOrderItems($orderB, [
            ['line_total' => '40.00', 'vendor_id' => 2],
        ]);

        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-partial-cancel-001',
        ));

        $this->assertCount(2, $invoice->orders);
        $this->assertSame('100.00', (string) $invoice->grand_total);

        // Cancel order A only.
        $orderA->forceFill(['status' => OrderStatus::CANCELLED])->save();

        // Settle a full refund for order A's line.
        $refund = $this->createSettledRefund($orderA, [
            ['order_item_id' => (int) $itemA->id, 'amount' => '60.00', 'tax_amount' => '0.00'],
        ]);
        $orderA->forceFill(['refunded_total' => '60.00'])->save();

        $creditNote = $this->creditNotes->issueForRefund($refund);

        // Exactly one credit note, for order A's amount, against the shared invoice.
        $this->assertSame($invoice->id, $creditNote->invoice_id);
        $this->assertSame('60.00', (string) $creditNote->subtotal);
        $this->assertSame('60.00', (string) $creditNote->grand_total);
        $this->assertSame(1, CreditNote::where('invoice_id', $invoice->id)->count());

        // Order B and its portion of the invoice are completely untouched.
        $orderB->refresh();
        $this->assertSame(OrderStatus::PENDING, $orderB->status);
        $this->assertSame('0.00', (string) $orderB->refunded_total);
        $this->assertSame('40.00', (string) $orderB->grand_total);

        $invoiceItemB = $invoice->items()->where('order_item_id', $itemB->id)->first();
        $this->assertNotNull($invoiceItemB);
        $this->assertSame('40.00', (string) $invoiceItemB->line_total);

        // The invoice itself: order A is fully refunded, order B is not —
        // overall invoice status reflects a PARTIAL credit, not full.
        $this->assertSame(
            InvoiceStatus::PARTIALLY_CREDITED,
            $invoice->fresh()->status,
        );
    }

    public function test_refunding_every_order_on_the_invoice_moves_it_to_fully_credited(): void
    {
        $orderA = $this->createPaidOrder('60.00');
        [$itemA] = $this->createOrderItems($orderA, [['line_total' => '60.00', 'vendor_id' => 1]]);

        $orderB = $this->createPaidOrder('40.00', (int) $orderA->user_id);
        [$itemB] = $this->createOrderItems($orderB, [['line_total' => '40.00', 'vendor_id' => 2]]);

        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders(
            [$orderA->fresh(), $orderB->fresh()],
            (int) $orderA->user_id,
            'idem-partial-cancel-002',
        ));

        $refundA = $this->createSettledRefund($orderA, [
            ['order_item_id' => (int) $itemA->id, 'amount' => '60.00'],
        ]);
        $orderA->forceFill(['refunded_total' => '60.00'])->save();
        $this->creditNotes->issueForRefund($refundA);

        $refundB = $this->createSettledRefund($orderB, [
            ['order_item_id' => (int) $itemB->id, 'amount' => '40.00'],
        ]);
        $orderB->forceFill(['refunded_total' => '40.00'])->save();
        $this->creditNotes->issueForRefund($refundB);

        $this->assertSame(2, CreditNote::where('invoice_id', $invoice->id)->count());
        $this->assertSame(
            InvoiceStatus::CREDITED,
            $invoice->fresh()->status,
        );
    }
}
