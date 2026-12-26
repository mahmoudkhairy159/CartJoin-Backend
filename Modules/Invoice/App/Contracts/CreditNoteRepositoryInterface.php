<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Invoice\App\Enums\CreditNoteSource;
use Modules\Invoice\App\Models\CreditNote;

interface CreditNoteRepositoryInterface
{
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): ?CreditNote;

    public function detailForTenant(int $tenantId, int $creditNoteId): ?CreditNote;

    public function create(array $data): CreditNote;

    public function findBySource(int $tenantId, CreditNoteSource $source, int $sourceId): ?CreditNote;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $creditNoteId): CreditNote;
}
