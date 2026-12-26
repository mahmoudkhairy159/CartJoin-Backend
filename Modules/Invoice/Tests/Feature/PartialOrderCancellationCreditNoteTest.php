<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvoiceNotCreditableException;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\CreditNoteItem;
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

    public function test_a_vetoed_credit_line_rolls_back_the_note_and_a_valid_historical_refund_can_retry(): void
    {
        $order = $this->createPaidOrder('60.00');
        [$item] = $this->createOrderItems($order, [['line_total' => '60.00']]);
        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders([$order], (int) $order->user_id, 'legacy-refund'));
        // Historical invoice lines may lack their optional order item reference.
        DB::table('invoice_items')->where('invoice_id', $invoice->id)->update(['order_item_id' => null]);
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '20.00']]);
        $veto = true;
        CreditNoteItem::creating(static function () use (&$veto): bool {
            return ! $veto;
        });
        try {
            $this->creditNotes->issueForRefund($refund);
            self::fail('A missing credit line must abort issuance.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('CreditNoteItem', $error->getMessage());
        }
        $this->assertDatabaseCount('credit_notes', 0);
        self::assertSame('0.00', (string) $invoice->fresh()->amount_credited);
        $veto = false;
        $note = $this->creditNotes->issueForRefund($refund);
        self::assertSame('20.00', (string) $note->grand_total);
        self::assertNull($note->items()->sole()->invoice_item_id);
        self::assertSame($note->id, $this->creditNotes->issueForRefund($refund)->id);
    }

    public function test_a_refund_line_from_a_sibling_order_cannot_be_credited(): void
    {
        $first = $this->createPaidOrder('60.00');
        $second = $this->createPaidOrder('40.00', (int) $first->user_id);
        $this->createOrderItems($first, [['line_total' => '60.00']]);
        [$other] = $this->createOrderItems($second, [['line_total' => '40.00']]);
        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders(
            [$first, $second], (int) $first->user_id, 'idem-credit-mismatch',
        ));
        $refund = $this->createSettledRefund($first, [['order_item_id' => $other->id, 'amount' => '20.00']]);
        try {
            $this->creditNotes->issueForRefund($refund);
            self::fail('The refund must refer to its own order lines.');
        } catch (InvoiceNotCreditableException $error) {
            self::assertFalse($error->retryable);
        }
        self::assertSame('0.00', (string) $invoice->fresh()->amount_credited);
        $this->assertDatabaseCount('credit_notes', 0);
    }

    public function test_issued_cancellation_credits_only_the_selected_order_once(): void
    {
        $first = $this->createPaidOrder('60.00');
        $second = $this->createPaidOrder('40.00', (int) $first->user_id);
        $this->createOrderItems($first, [['line_total' => '60.00']]);
        $this->createOrderItems($second, [['line_total' => '40.00']]);
        $invoice = $this->invoices->finalize($this->invoices->issueForOrders(
            [$first, $second], (int) $first->user_id, 'idem-issued-cancel',
        ));
        $first->refresh()->forceFill(['status' => OrderStatus::CANCELLED])->save();

        $note = $this->creditNotes->issueForOrderCancellation($first);
        self::assertNotNull($note);
        self::assertSame('60.00', (string) $note->grand_total);
        self::assertSame($note->id, $this->creditNotes->issueForOrderCancellation($first)->id);
        self::assertSame('40.00', (string) $invoice->fresh()->amount_due);
        self::assertSame(1, CreditNote::query()->where('invoice_id', $invoice->id)->count());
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
