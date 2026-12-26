<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Contracts\CreditNoteRepositoryInterface;
use Modules\Invoice\App\Enums\CreditNoteSource;
use Modules\Invoice\App\Models\CreditNote;

class CreditNoteRepository extends CustomBaseRepository implements CreditNoteRepositoryInterface
{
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
        return CreditNote::create($data);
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
}
