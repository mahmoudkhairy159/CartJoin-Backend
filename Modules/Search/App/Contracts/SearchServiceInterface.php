<?php

declare(strict_types=1);

namespace Modules\Search\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SearchServiceInterface
{
    /**
     * Search published products by keyword with optional filters.
     * Dispatches an async log after computing results.
     */
    public function searchProducts(int $tenantId, string $query, array $filters = [], int $perPage = 12, bool $preview = false): LengthAwarePaginator;

    /**
     * Retrieve one tenant's search query log.
     *
     * $tenantId is applied last and overrides any tenantId in $filters, so a
     * caller cannot widen the scope past the resolved tenant.
     */
    public function getTenantQueryLog(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Retrieve search query logs across any/all tenants (admin surface only).
     */
    public function getQueryLog(array $filters = [], int $perPage = 15): LengthAwarePaginator;
    public function analytics(?int $tenantId, array $filters): array;
}
