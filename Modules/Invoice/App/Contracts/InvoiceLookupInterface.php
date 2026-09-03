<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

/**
 * Thin, read-only cross-module contract for downstream modules (Order today)
 * that want to display "this order has an invoice" without depending on
 * Invoice's models, services, or full InvoiceServiceInterface surface.
 *
 * Deliberately returns plain arrays, never an Invoice model — a consumer
 * that only needs a display summary should never be able to accidentally
 * mutate or over-fetch an Invoice. Mirrors this codebase's existing lazy
 * cross-module pattern (Order -> Wallet/Loyalty/GiftCard contracts), but in
 * the opposite dependency direction: the consumer here is Order, the owner
 * is Invoice, and Order depends only on this narrow interface.
 */
interface InvoiceLookupInterface
{
    /**
     * @return array{invoice_number: string, status: int, status_label: string, pdf_ready: bool}|null
     *               Null when no invoice exists yet (payment not captured,
     *               or invoicing disabled for the tenant) — never an error.
     */
    public function summaryForOrder(int $orderId, int $tenantId): ?array;

    /**
     * Batched form of summaryForOrder() for list endpoints — avoids N+1
     * queries when rendering a paginated order list.
     *
     * @param  list<int>  $orderIds
     * @return array<int, array{invoice_number: string, status: int, status_label: string, pdf_ready: bool}> keyed by order id
     */
    public function summariesForOrders(array $orderIds, int $tenantId): array;
}
