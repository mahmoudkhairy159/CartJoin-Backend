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
    public function searchProducts(int $tenantId, string $query, array $filters = [], int $perPage = 12): LengthAwarePaginator;

    /**
     * Retrieve search query logs for the given tenant, with optional filters.
     */
    public function getQueryLog(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Retrieve search query logs across all tenants (admin surface).
     */
    public function getAllQueryLogs(array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
