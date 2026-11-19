<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Events\CreditNoteIssued;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\App\Exceptions\InvoiceNotFoundForRefundException;
use Modules\Invoice\App\Jobs\RenderCreditNotePdfJob;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\CreditNoteItem;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Invoice\App\Repositories\CreditNoteRepository;
use Modules\Invoice\App\Repositories\InvoiceRepository;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Enums\RefundStatus;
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
        $tenantId = (int) $refund->tenant_id;

        return DB::transaction(function () use ($refund, $tenantId): CreditNote {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $existing = $this->creditNoteRepository->findByRefundId($tenantId, (int) $refund->id);
            if ($existing !== null) {
                return $existing;
            }

            $refund = Refund::where('tenant_id', $tenantId)->whereKey($refund->id)->lockForUpdate()->first();
            if ($refund?->status !== RefundStatus::SUCCEEDED) {
                throw new InvalidInvoiceTransitionException('A credit note requires a settled refund.');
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
            $sequence = $this->numberGenerator->allocate($tenantId, InvoiceSeries::CREDIT_NOTE);
            $creditNote = $this->creditNoteRepository->create([
                'tenant_id' => $tenantId,
                'credit_note_number' => $sequence->number,
                ...$sequence->attributes(),
                'invoice_id' => $invoice->id,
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

            $this->transitionInvoiceStatus($invoice);
            CreditNoteIssued::dispatch($creditNote);
            RenderCreditNotePdfJob::dispatch($tenantId, (int) $creditNote->id, (string) Str::uuid())->afterCommit();

            return $creditNote;
        }, 3);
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

        Invoice::where('tenant_id', $locked->tenant_id)->whereKey($locked->id)->update(['status' => $status]);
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

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote
    {
        return $this->creditNoteRepository->findForUser($userId, $tenantId, $creditNoteId);
    }
}
