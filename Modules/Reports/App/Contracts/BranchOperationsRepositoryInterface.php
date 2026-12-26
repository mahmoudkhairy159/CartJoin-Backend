<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface BranchOperationsRepositoryInterface
{
    public function operations(int $tenantId, ?array $allowed, ?int $branchId, int $perPage): LengthAwarePaginator;
}
