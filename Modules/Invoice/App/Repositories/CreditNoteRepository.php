<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Contracts\CreditNoteRepositoryInterface;
use Modules\Invoice\App\Enums\CreditNoteSource;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\CreditNoteItem;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Invoice\App\Repositories\Concerns\ChecksDocumentWrites;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;

class CreditNoteRepository extends CustomBaseRepository implements CreditNoteRepositoryInterface
{
    use ChecksDocumentWrites;

    public function model(): string
    {
        return CreditNote::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return CreditNote::where('tenant_id', $tenantId)
            ->with('invoice:id,invoice_number')
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findById(int $id, int $tenantId): ?CreditNote
    {
        return CreditNote::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();
    }

    public function detailForTenant(int $tenantId, int $creditNoteId): ?CreditNote
    {
        return CreditNote::where('tenant_id', $tenantId)->with('items')->find($creditNoteId);
    }

    public function create(array $data): CreditNote
    {
        return $this->persistDocument(new CreditNote($data));
    }

    /**
     * Idempotency lookup for CreditNoteService::issueForRefund() —
     * `credit_notes.refund_id` is unique, so at most one row can exist.
     */
    public function findByRefundId(int $tenantId, int $refundId): ?CreditNote
    {
        return CreditNote::where('tenant_id', $tenantId)->where('refund_id', $refundId)->lockForUpdate()->first();
    }

    /**
     * Source-scoped idempotency lookup (BE-2 item 3) — guarded by the
     * UNIQUE (source_type, source_id) index for both REFUND and
     * ORDER_CANCELLATION credit notes.
     */
    public function findBySource(int $tenantId, CreditNoteSource $source, int $sourceId): ?CreditNote
    {
        return CreditNote::where('tenant_id', $tenantId)
            ->where('source_type', $source->value)
            ->where('source_id', $sourceId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->forUser($userId, $tenantId)
            ->filter(array_intersect_key($filters, array_flip(['tenantId', 'invoiceId', 'refundId', 'orderId', 'issuedAtFrom', 'issuedAtTo'])));

        // The staff search also checks private storage paths. Buyers can
        // look up only the references displayed on their own documents.
        $reference = trim($filters['search'] ?? '');
        if ($reference !== '') {
            $pattern = '%'.$reference.'%';
            $query->where(fn (Builder $match) => $match->whereLike('credit_note_number', $pattern)
                ->orWhereHas('invoice', fn (Builder $invoice) => $invoice->where('tenant_id', $tenantId)
                    ->where('user_id', $userId)->whereLike('invoice_number', $pattern)));
        }

        return $query->latest()->orderByDesc('id')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote
    {
        return $this->forUser($userId, $tenantId)->findOrFail($creditNoteId);
    }

    private function forUser(int $userId, int $tenantId): Builder
    {
        return CreditNote::where('tenant_id', $tenantId)
            ->whereHas('invoice', fn (Builder $invoice) => $invoice->where('user_id', $userId)->where('tenant_id', $tenantId))
            ->with('invoice.currency');
    }

    public function lockRefund(int $tenantId, int $refundId): ?Refund
    {
        return Refund::query()->where('tenant_id', $tenantId)->lockForUpdate()->find($refundId);
    }

    public function sourceOrder(int $tenantId, int $orderId): ?Order
    {
        return Order::query()->where('tenant_id', $tenantId)->find($orderId);
    }

    public function refundLines(Refund $refund): Collection
    {
        return RefundItem::query()->where('refund_id', $refund->id)
            ->with(['orderItem' => fn ($lines) => $lines->where('tenant_id', $refund->tenant_id)
                ->where('order_id', $refund->order_id)->select('id')])->get();
    }

    public function invoiceLines(Invoice $invoice, Order $order, array $excluded = []): Collection
    {
        // Invoice items inherit ownership from the invoice, with no separate tenant column.
        $sourceLines = OrderItem::query()->where('tenant_id', $invoice->tenant_id)->where('order_id', $order->id)->select('id');

        return InvoiceItem::query()->where('invoice_id', $invoice->id)
            ->whereIn('order_item_id', $sourceLines)->whereNotIn('id', $excluded)->orderBy('id')->get();
    }

    public function recordLine(CreditNote $note, array $attributes): void
    {
        $this->persistDocument(new CreditNoteItem(['credit_note_id' => $note->id] + $attributes));
    }

    public function orderRefundTotals(Invoice $invoice): Collection
    {
        return $invoice->orders()->where('tenant_id', $invoice->tenant_id)->where('user_id', $invoice->user_id)
            ->where('currency_id', $invoice->currency_id)->get(['refunded_total', 'grand_total']);
    }

    public function markCredited(Invoice $invoice, InvoiceStatus $status): void
    {
        Invoice::query()->where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)
            ->update(['status' => $status, 'pdf_path' => null]);
    }

    public function liveTotals(Invoice $invoice): ?Order
    {
        return Order::query()->where('invoice_id', $invoice->id)->where('tenant_id', $invoice->tenant_id)
            ->where('user_id', $invoice->user_id)->where('currency_id', $invoice->currency_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->selectRaw('COALESCE(SUM(subtotal), 0) AS subtotal, COALESCE(SUM(discount_total), 0) AS discount_total,
                COALESCE(SUM(tax_total), 0) AS tax_total, COALESCE(SUM(shipping_total), 0) AS shipping_total,
                COALESCE(SUM(grand_total), 0) AS grand_total')
            ->first();
    }

    public function repriceDraft(Invoice $invoice, array $totals): void
    {
        Invoice::query()->where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)
            ->where('status', InvoiceStatus::DRAFT->value)->whereNull('invoice_number')
            ->update(array_intersect_key($totals, array_flip([
                'subtotal', 'discount_total', 'tax_total', 'shipping_total', 'grand_total', 'amount_due',
            ])));
    }
}
