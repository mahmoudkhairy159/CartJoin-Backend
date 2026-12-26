<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Invoice\App\Enums\CreditNoteSource;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;
use Modules\Refund\App\Models\Refund;

interface CreditNoteRepositoryInterface
{
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): ?CreditNote;

    public function detailForTenant(int $tenantId, int $creditNoteId): ?CreditNote;

    public function create(array $data): CreditNote;

    public function findBySource(int $tenantId, CreditNoteSource $source, int $sourceId): ?CreditNote;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote;

    public function lockRefund(int $tenantId, int $refundId): ?Refund;

    public function sourceOrder(int $tenantId, int $orderId): ?Order;

    public function refundLines(Refund $refund): Collection;

    public function invoiceLines(Invoice $invoice, Order $order, array $excluded = []): Collection;

    public function recordLine(CreditNote $note, array $attributes): void;

    public function orderRefundTotals(Invoice $invoice): Collection;

    public function markCredited(Invoice $invoice, InvoiceStatus $status): void;

    public function liveTotals(Invoice $invoice): ?Order;

    public function repriceDraft(Invoice $invoice, array $totals): void;
}
