<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Events\CreditNoteIssued;
use Modules\Invoice\App\Exceptions\InvoiceNotFoundForRefundException;
use Modules\Invoice\App\Jobs\RenderCreditNotePdfJob;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\CreditNoteItem;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Invoice\App\Repositories\CreditNoteRepository;
use Modules\Invoice\App\Repositories\InvoiceRepository;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;

/**
 * Issues exactly one credit note per settled refund (REQ-078-009,
 * REQ-078-010), never recomputing a tax split — every `refund_items.amount` /
 * `refund_items.tax_amount` pair is copied onto `credit_note_items` verbatim,
 * mirroring the allocation RefundService already committed.
 */
class CreditNoteService implements CreditNoteServiceInterface
{
    public function __construct(
        protected readonly CreditNoteRepository $creditNoteRepository,
        protected readonly InvoiceRepository $invoiceRepository,
        protected readonly InvoiceNumberGeneratorInterface $numberGenerator,
    ) {}

    public function issueForRefund(Refund $refund): CreditNote
    {
        // Idempotency pre-check (REQ-078-009/010): `credit_notes.refund_id`
        // is unique, so a second call for the same refund is a no-op that
        // returns the already-persisted row rather than erroring.
        $existing = $this->creditNoteRepository->findByRefundId((int) $refund->id);

        if ($existing !== null) {
            return $existing;
        }

        // 079-multi-vendor-checkout: orders are no longer linked to their
        // invoice via the polymorphic invoiceable_type/id pair (retired for
        // the Order case) — read orders.invoice_id directly instead.
        $order = Order::where('id', (int) $refund->order_id)
            ->where('tenant_id', (int) $refund->tenant_id)
            ->first();

        $invoice = $order?->invoice_id !== null
            ? $this->invoiceRepository->findById((int) $order->invoice_id, (int) $refund->tenant_id)
            : null;

        if ($invoice === null) {
            // Caller (the queued listener) is responsible for logging this
            // edge case rather than throwing — invoicing may be disabled for
            // this tenant (spec Edge Cases).
            throw new InvoiceNotFoundForRefundException(
                (int) $refund->id,
                (int) $refund->order_id,
            );
        }

        try {
            return DB::transaction(function () use ($refund, $invoice): CreditNote {
                $refundItems = RefundItem::where('refund_id', $refund->id)->get();

                $subtotal = '0.00';
                $taxTotal = '0.00';

                $invoiceItemsByOrderItemId = InvoiceItem::where('invoice_id', $invoice->id)
                    ->whereNotNull('order_item_id')
                    ->get()
                    ->keyBy('order_item_id');

                // Number allocation runs inside its own short transaction
                // (InvoiceNumberGenerator's own DB::transaction, nested here
                // via savepoint) — never a second time for the same refund,
                // since the idempotency pre-check above already returned
                // early for a replay.
                $creditNoteNumber = $this->numberGenerator->next(
                    (int) $refund->tenant_id,
                    InvoiceSeries::CREDIT_NOTE->value,
                );

                foreach ($refundItems as $refundItem) {
                    $subtotal = bcadd($subtotal, (string) $refundItem->amount, 2);
                    $taxTotal = bcadd($taxTotal, (string) $refundItem->tax_amount, 2);
                }

                $shippingTotal = (string) ($refund->shipping_amount ?? '0.00');
                $grandTotal = bcadd(bcadd($subtotal, $taxTotal, 2), $shippingTotal, 2);

                $creditNote = $this->creditNoteRepository->create([
                    'tenant_id' => (int) $refund->tenant_id,
                    'credit_note_number' => $creditNoteNumber,
                    'invoice_id' => $invoice->id,
                    'refund_id' => $refund->id,
                    'subtotal' => $subtotal,
                    'shipping_total' => $shippingTotal,
                    'tax_total' => $taxTotal,
                    'grand_total' => $grandTotal,
                    'issued_at' => now(),
                ]);

                foreach ($refundItems as $refundItem) {
                    $invoiceItem = $invoiceItemsByOrderItemId->get((int) $refundItem->order_item_id);

                    CreditNoteItem::create([
                        'credit_note_id' => $creditNote->id,
                        'invoice_item_id' => $invoiceItem?->id,
                        'refund_item_id' => $refundItem->id,
                        'quantity' => $refundItem->quantity,
                        // Verbatim transcription — never recomputed here.
                        'amount' => (string) $refundItem->amount,
                        'tax_amount' => (string) $refundItem->tax_amount,
                    ]);
                }

                $this->transitionInvoiceStatus($invoice);

                CreditNoteIssued::dispatch($creditNote);
                RenderCreditNotePdfJob::dispatch($creditNote->id, (string) Str::uuid());

                return $creditNote;
            });
        } catch (QueryException $e) {
            // A concurrent duplicate call raced us on the unique
            // credit_notes.refund_id constraint — the other request won;
            // adopt its row instead of erroring (REQ-078-009/010).
            if ($this->isDuplicateKeyViolation($e)) {
                $existing = $this->creditNoteRepository->findByRefundId((int) $refund->id);

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * REQ-078-008: the parent invoice moves to `credited` once the order is
     * fully refunded (orders.refunded_total >= orders.grand_total, the
     * ledger Refund itself maintains), otherwise `partially_credited`.
     *
     * 079-multi-vendor-checkout: an invoice can now have N child orders —
     * "fully refunded" means every one of them is, not just the single
     * order the pre-079 invoiceable relationship pointed at.
     *
     * Guarded by `InvoiceStatus::creditableValues()`: crediting presupposes
     * captured money, so only a paid (or already partially credited) invoice
     * may transition here. Without the guard, a refund settling against an
     * invoice that had meanwhile been CANCELLED would silently move it to
     * CREDITED — a state change nobody requested, bypassing the deliberate
     * transitions in `InvoiceService::cancel()`. Re-read under a row lock so
     * the check and the write cannot straddle a concurrent status change.
     */
    private function transitionInvoiceStatus(Invoice $invoice): void
    {
        /** @var Invoice|null $locked */
        $locked = Invoice::where('id', $invoice->id)->lockForUpdate()->first();

        if ($locked === null) {
            return;
        }

        if (! in_array($locked->status->value, InvoiceStatus::creditableValues(), true)) {
            Log::warning('CreditNoteService: refusing to credit an invoice that is not in a creditable status.', [
                'invoice_id' => $locked->id,
                'tenant_id' => $locked->tenant_id,
                'current_status' => $locked->status->value,
            ]);

            return;
        }

        $orders = $locked->orders()->get(['refunded_total', 'grand_total']);

        $fullyRefunded = $orders->isNotEmpty() && $orders->every(
            fn (Order $order): bool => bccomp((string) $order->refunded_total, (string) $order->grand_total, 2) >= 0
        );

        $status = $fullyRefunded ? InvoiceStatus::CREDITED : InvoiceStatus::PARTIALLY_CREDITED;

        Invoice::where('id', $locked->id)->update(['status' => $status]);
    }

    private function isDuplicateKeyViolation(QueryException $e): bool
    {
        // MySQL 1062 = duplicate entry for a unique index; SQLSTATE 23000
        // covers the driver-agnostic integrity-constraint-violation class
        // used by the in-memory SQLite connection the test suite runs on.
        return $e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    // ------------------------------------------------------------------
    // List / find delegation
    // ------------------------------------------------------------------

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->creditNoteRepository->list($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $tenantId, int $creditNoteId): ?CreditNote
    {
        return $this->creditNoteRepository->findById($creditNoteId, $tenantId);
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->creditNoteRepository->listForUser($userId, $tenantId, $filters, $perPage);
    }
}
