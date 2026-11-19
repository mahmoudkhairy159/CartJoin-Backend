<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Refund\App\Models\Refund;

interface CreditNoteServiceInterface
{
    /**
     * Issue exactly one credit note per settled refund (REQ-078-009,
     * REQ-078-010). Idempotent: a second call for the same refund returns
     * the existing credit note instead of creating a duplicate.
     */
    public function issueForRefund(Refund $refund): CreditNote;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $creditNoteId): ?CreditNote;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote;
}
