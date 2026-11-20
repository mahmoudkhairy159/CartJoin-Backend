<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Models\Order;

/**
 * 079-multi-vendor-checkout + BE-2 item 3: keep the umbrella invoice's
 * state consistent with its child orders on the failure/cancellation side.
 *
 * When a child order of an invoice is cancelled:
 *  - ALL children cancelled → the invoice can never be paid and is moved to
 *    CANCELLED via InvoiceService::cancel(). A numberless DRAFT consumes no
 *    number and produces no credit note; a numbered invoice keeps its
 *    number and its cancel record. A PAID invoice is left untouched —
 *    refunds of paid orders are represented by credit notes, never by
 *    cancelling the invoice (REQ-078-007).
 *  - Siblings still live AND the invoice is finalised (numbered) → an
 *    ORDER_CANCELLATION credit note is issued for the cancelled order's
 *    lines, tax and shipping, and the invoice amounts are recalculated
 *    (BE-2 item 3 — audit H1).
 *  - Siblings still live AND the invoice is still a numberless DRAFT → the
 *    draft is not a legal document, so its header totals are simply
 *    recomputed from the remaining live orders. No credit note.
 *
 * Queued + after-commit: OrderCancelled is dispatched inside OrderService's
 * transaction; reading child-order status before that commit could see a
 * stale row. Idempotent — a second delivery finds the work already done and
 * returns.
 */
class CancelInvoiceWhenAllOrdersCancelled implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'default';

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly InvoiceServiceInterface $invoiceService,
        private readonly CreditNoteServiceInterface $creditNotes,
    ) {}

    public function handle(OrderCancelled $event): void
    {
        $invoiceId = $event->order->invoice_id;

        if ($invoiceId === null) {
            return;
        }

        /** @var Invoice|null $invoice */
        $invoice = Invoice::query()->find($invoiceId);

        if ($invoice === null) {
            return;
        }

        if (! in_array($invoice->status->value, InvoiceStatus::cancellableValues(), true)) {
            // PAID / CANCELLED / CREDITED — nothing to do; paid invoices
            // are reversed through credit notes only.
            return;
        }

        $liveSiblings = Order::query()
            ->where('invoice_id', $invoice->id)
            ->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->exists();

        if ($liveSiblings) {
            if ($invoice->isFinalized()) {
                // BE-2 item 3: numbered + unpaid + siblings live → credit
                // note for the cancelled order's share.
                $this->creditNotes->issueForOrderCancellation($event->order->fresh());
            } else {
                // Numberless draft: re-price the header from live orders.
                $this->creditNotes->repriceDraftForLostOrder($invoice->fresh());
            }

            return;
        }

        try {
            $this->invoiceService->cancel(
                $invoice,
                'All child orders cancelled (last: order #'.$event->order->id.'). '.$event->reason,
            );
        } catch (InvalidInvoiceTransitionException $e) {
            // Raced by another delivery / an explicit cancel — already past
            // a cancellable status, which is the desired end state.
            Log::info('CancelInvoiceWhenAllOrdersCancelled: invoice no longer cancellable, skipping.', [
                'invoice_id' => $invoice->id,
                'order_id' => $event->order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
