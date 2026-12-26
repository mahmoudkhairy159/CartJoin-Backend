<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Invoice\App\Contracts\CreditNoteRepositoryInterface;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\CreditNoteSource;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Events\CreditNoteIssued;
use Modules\Invoice\App\Exceptions\InvoiceNotCreditableException;
use Modules\Invoice\App\Exceptions\InvoiceNotFoundForRefundException;
use Modules\Invoice\App\Jobs\RenderCreditNotePdfJob;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\CreditNoteItem;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;

/**
 * Issues exactly one credit note per settled refund (REQ-078-009,
 * REQ-078-010), never recomputing a tax split — every `refund_items.amount` /
 * `refund_items.tax_amount` pair is copied onto `credit_note_items` verbatim,
 * mirroring the allocation RefundService already committed.
 *
 * BE-2 items 3 + 4: credit notes now carry a `source` (REFUND or
 * ORDER_CANCELLATION), the invoice's creditability is checked **before** a
 * sequence number is consumed (a not-yet-creditable invoice throws so the
 * queued listener retries instead of numbering and logging), and the
 * invoice's stored amounts are recalculated after every issuance.
 */
class CreditNoteService implements CreditNoteServiceInterface
{
    public function __construct(
        protected readonly CreditNoteRepositoryInterface $creditNoteRepository,
        protected readonly InvoiceRepositoryInterface $invoiceRepository,
        protected readonly InvoiceNumberGeneratorInterface $numberGenerator,
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {}

    public function issueForRefund(Refund $refund): CreditNote
    {
        $tenantId = (int) $refund->tenant_id;

        return DB::transaction(function () use ($refund, $tenantId): CreditNote {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $existing = $this->creditNoteRepository->findBySource($tenantId, CreditNoteSource::REFUND, (int) $refund->id);
            if ($existing !== null) {
                return $existing;
            }

            $refund = Refund::where('tenant_id', $tenantId)->whereKey($refund->id)->lockForUpdate()->first();
            if ($refund?->status !== RefundStatus::SUCCEEDED) {
                throw new InvoiceNotCreditableException('A credit note requires a settled refund.', retryable: false);
            }

            $order = Order::where('tenant_id', $tenantId)->whereKey($refund->order_id)->first();
            $invoice = $order?->invoice_id !== null
                ? $this->invoiceRepository->findById((int) $order->invoice_id, $tenantId)
                : null;
            if ($invoice === null) {
                throw new InvoiceNotFoundForRefundException((int) $refund->id, (int) $refund->order_id);
            }

            $refundItems = RefundItem::where('refund_id', $refund->id)->get();
            $invoiceItemsByOrderItemId = InvoiceItem::where('invoice_id', $invoice->id)
                ->whereNotNull('order_item_id')->get()->keyBy('order_item_id');

            $subtotal = '0.00';
            $taxTotal = '0.00';
            foreach ($refundItems as $refundItem) {
                $subtotal = bcadd($subtotal, (string) $refundItem->amount, 2);
                $taxTotal = bcadd($taxTotal, (string) $refundItem->tax_amount, 2);
            }

            $shippingTotal = (string) ($refund->shipping_amount ?? '0.00');

            // BE-2 item 4: the creditability guard runs BEFORE the number is
            // consumed. A race (the paid status hasn't landed yet) throws a
            // retryable domain exception so the queued listener backs off and
            // retries — never "number, then log" (audit M1).
            $this->assertInvoiceCreditable($invoice);

            $sequence = $this->numberGenerator->allocate($tenantId, InvoiceSeries::CREDIT_NOTE);
            $creditNote = $this->creditNoteRepository->create([
                'tenant_id' => $tenantId,
                'credit_note_number' => $sequence->number,
                ...$sequence->attributes(),
                'invoice_id' => $invoice->id,
                'source_type' => CreditNoteSource::REFUND,
                'source_id' => $refund->id,
                'refund_id' => $refund->id,
                'subtotal' => $subtotal,
                'shipping_total' => $shippingTotal,
                'tax_total' => $taxTotal,
                'grand_total' => bcadd(bcadd($subtotal, $taxTotal, 2), $shippingTotal, 2),
                'issued_at' => $sequence->issuedAt,
            ]);

            foreach ($refundItems as $refundItem) {
                $invoiceItem = $invoiceItemsByOrderItemId->get((int) $refundItem->order_item_id);

                CreditNoteItem::create([
                    'credit_note_id' => $creditNote->id,
                    'invoice_item_id' => $invoiceItem?->id,
                    'refund_item_id' => $refundItem->id,
                    'quantity' => $refundItem->quantity,
                    'amount' => (string) $refundItem->amount,
                    'tax_amount' => (string) $refundItem->tax_amount,
                ]);
            }

            $this->afterIssued($invoice, $creditNote);

            return $creditNote;
        }, 3);
    }

    /**
     * BE-2 item 3: a vendor order cancelled while its umbrella invoice is
     * already FINALISED (numbered) and still payable produces an
     * ORDER_CANCELLATION credit note for that order's lines, tax and
     * shipping. The invoice keeps its grand total (it is a legal document);
     * `amount_credited` rises so the buyer is asked to pay exactly
     * `grand_total − amount_credited` (minus tenders) afterwards.
     *
     * Idempotent per (source_type=ORDER_CANCELLATION, source_id=order id).
     *
     * @param  array<int, int>  $excludedInvoiceItemIds  Invoice items already
     *                                                   covered by another credit note (e.g. a prior partial refund) — skipped
     *                                                   so a cancellation never credits the same line twice.
     */
    public function issueForOrderCancellation(Order $order, array $excludedInvoiceItemIds = []): ?CreditNote
    {
        $tenantId = (int) $order->tenant_id;

        return DB::transaction(function () use ($order, $tenantId, $excludedInvoiceItemIds): ?CreditNote {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            $existing = $this->creditNoteRepository->findBySource($tenantId, CreditNoteSource::ORDER_CANCELLATION, (int) $order->id);
            if ($existing !== null) {
                return $existing;
            }

            $invoice = $order->invoice_id !== null
                ? $this->invoiceRepository->findById((int) $order->invoice_id, $tenantId)
                : null;
            if ($invoice === null || ! $invoice->isFinalized()) {
                // Numberless drafts are re-priced instead (the caller —
                // CancelInvoiceWhenAllOrdersCancelled — handles that); a
                // missing invoice has nothing to credit.
                return null;
            }

            // A numbered invoice that is no longer payable cannot take a
            // cancellation credit: PAID is reversed through refunds
            // (OrderReturn), CANCELLED has nothing payable, CREDITED is
            // already fully reversed.
            if (! in_array($invoice->status->value, [InvoiceStatus::ISSUED->value, InvoiceStatus::PARTIALLY_PAID->value], true)) {
                return null;
            }

            $invoiceItems = InvoiceItem::where('invoice_id', $invoice->id)
                ->where('tenant_id', $tenantId)
                ->whereIn('order_item_id', $order->items()->pluck('id'))
                ->whereNotIn('id', $excludedInvoiceItemIds)
                ->orderBy('id')
                ->get();
            if ($invoiceItems->isEmpty()) {
                return null;
            }

            $subtotal = '0.00';
            $taxTotal = '0.00';
            foreach ($invoiceItems as $invoiceItem) {
                $subtotal = bcadd($subtotal, bcsub((string) $invoiceItem->line_subtotal, (string) $invoiceItem->discount_amount, 2), 2);
                $taxTotal = bcadd($taxTotal, (string) $invoiceItem->tax_amount, 2);
            }

            $shippingTotal = (string) $order->shipping_total;
            $grandTotal = bcadd(bcadd($subtotal, $taxTotal, 2), $shippingTotal, 2);

            $sequence = $this->numberGenerator->allocate($tenantId, InvoiceSeries::CREDIT_NOTE);
            $creditNote = $this->creditNoteRepository->create([
                'tenant_id' => $tenantId,
                'credit_note_number' => $sequence->number,
                ...$sequence->attributes(),
                'invoice_id' => $invoice->id,
                'source_type' => CreditNoteSource::ORDER_CANCELLATION,
                'source_id' => $order->id,
                'refund_id' => null,
                'subtotal' => $subtotal,
                'shipping_total' => $shippingTotal,
                'tax_total' => $taxTotal,
                'grand_total' => $grandTotal,
                'issued_at' => $sequence->issuedAt,
            ]);

            foreach ($invoiceItems as $invoiceItem) {
                CreditNoteItem::create([
                    'credit_note_id' => $creditNote->id,
                    'invoice_item_id' => $invoiceItem->id,
                    'refund_item_id' => null,
                    'quantity' => $invoiceItem->quantity,
                    'amount' => bcsub((string) $invoiceItem->line_subtotal, (string) $invoiceItem->discount_amount, 2),
                    'tax_amount' => (string) $invoiceItem->tax_amount,
                ]);
            }

            $this->afterIssued($invoice, $creditNote);

            return $creditNote;
        }, 3);
    }

    /**
     * BE-2 item 4: the guard runs under the tenant lock, BEFORE a sequence
     * number is consumed. Not creditable yet (e.g. the paid status hasn't
     * landed because the mark-paid listener is still queued) throws a
     * RETRYABLE domain exception so the queued listener backs off and
     * retries. Numbering first and merely logging (audit M1) is gone.
     */
    private function assertInvoiceCreditable(Invoice $invoice): void
    {
        if (! in_array($invoice->status->value, InvoiceStatus::creditableValues(), true)) {
            throw new InvoiceNotCreditableException(
                'The invoice cannot be credited yet — it is not in a creditable status.',
                retryable: in_array($invoice->status->value, InvoiceStatus::payableValues(), true),
            );
        }
    }

    /**
     * Shared post-issuance work: invoice status transition, amount
     * recalculation, domain event and PDF render.
     */
    private function afterIssued(Invoice $invoice, CreditNote $creditNote): void
    {
        $this->transitionInvoiceStatus($invoice);
        $this->invoiceService->recalculateAmounts($invoice);
        CreditNoteIssued::dispatch($creditNote);
        RenderCreditNotePdfJob::dispatch((int) $creditNote->tenant_id, (int) $creditNote->id, (string) Str::uuid())->afterCommit();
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
     *
     * A cached PDF would print the old status, so the status-changing
     * update clears `pdf_path` (BE-2 item 7 invalidation strategy).
     */
    private function transitionInvoiceStatus(Invoice $invoice): void
    {
        /** @var Invoice|null $locked */
        $locked = Invoice::where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)->lockForUpdate()->first();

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

        Invoice::where('tenant_id', $locked->tenant_id)->whereKey($locked->id)->update([
            'status' => $status,
            'pdf_path' => null,
        ]);
    }

    /**
     * BE-2 item 3: a numberless DRAFT lost one of its orders. The draft is
     * not a legal document, so no credit note is needed — the header totals
     * are simply recomputed from the remaining live orders.
     */
    public function repriceDraftForLostOrder(Invoice $invoice): void
    {
        if ($invoice->isFinalized() || $invoice->status !== InvoiceStatus::DRAFT) {
            return;
        }

        DB::transaction(function () use ($invoice): void {
            DB::table('tenants')->where('id', $invoice->tenant_id)->lockForUpdate()->first();

            /** @var Invoice|null $locked */
            $locked = Invoice::where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)->lockForUpdate()->first();
            if ($locked === null || $locked->isFinalized() || $locked->status !== InvoiceStatus::DRAFT) {
                return;
            }

            $live = Order::query()
                ->where('invoice_id', $locked->id)
                ->where('tenant_id', $locked->tenant_id)
                ->where('status', '!=', OrderStatusCode::CANCELLED->value)
                ->selectRaw('COALESCE(SUM(subtotal), 0) AS subtotal, COALESCE(SUM(discount_total), 0) AS discount_total,
                    COALESCE(SUM(tax_total), 0) AS tax_total, COALESCE(SUM(shipping_total), 0) AS shipping_total,
                    COALESCE(SUM(grand_total), 0) AS grand_total')
                ->first();

            Invoice::where('tenant_id', $locked->tenant_id)->whereKey($locked->id)->update([
                'subtotal' => bcadd((string) ($live?->subtotal ?? '0'), '0', 2),
                'discount_total' => bcadd((string) ($live?->discount_total ?? '0'), '0', 2),
                'tax_total' => bcadd((string) ($live?->tax_total ?? '0'), '0', 2),
                'shipping_total' => bcadd((string) ($live?->shipping_total ?? '0'), '0', 2),
                'grand_total' => bcadd((string) ($live?->grand_total ?? '0'), '0', 2),
                'amount_due' => InvoiceService::amountDue(
                    bcadd((string) ($live?->grand_total ?? '0'), '0', 2),
                    (string) $locked->amount_paid,
                    (string) $locked->amount_credited,
                ),
            ]);
        }, 3);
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

    public function detailForTenant(int $tenantId, int $creditNoteId): ?CreditNote
    {
        return $this->creditNoteRepository->detailForTenant($tenantId, $creditNoteId);
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->creditNoteRepository->listForUser($userId, $tenantId, $filters, $perPage);
    }

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote
    {
        return $this->creditNoteRepository->findForUser($userId, $tenantId, $creditNoteId);
    }
}
