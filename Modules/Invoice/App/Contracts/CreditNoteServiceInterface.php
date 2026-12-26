<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Models\Refund;

interface CreditNoteServiceInterface
{
    /**
     * Issue exactly one credit note per settled refund (REQ-078-009,
     * REQ-078-010). Idempotent: a second call for the same refund returns
     * the existing credit note instead of creating a duplicate. Throws a
     * retryable domain exception when the invoice is not creditable YET
     * (BE-2 item 4) so the queued listener retries.
     */
    public function issueForRefund(Refund $refund): CreditNote;

    /**
     * BE-2 item 3: issue an ORDER_CANCELLATION credit note for a cancelled
     * vendor order on a finalised, still-payable umbrella invoice. Null
     * when there is nothing to credit (draft invoice, already credited,
     * invoice gone). Idempotent per cancelled order.
     *
     * @param  array<int, int>  $excludedInvoiceItemIds  lines already
     *                                                   covered by another credit note
     */
    public function issueForOrderCancellation(Order $order, array $excludedInvoiceItemIds = []): ?CreditNote;

    /**
     * BE-2 item 3: a numberless DRAFT lost one of its orders — recompute
     * its header totals from the remaining live orders. No credit note:
     * the draft is not a legal document.
     */
    public function repriceDraftForLostOrder(Invoice $invoice): void;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $creditNoteId): ?CreditNote;

    public function detailForTenant(int $tenantId, int $creditNoteId): ?CreditNote;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote;
}
