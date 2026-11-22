<?php

declare(strict_types=1);

namespace Modules\Reports\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface BranchOperationsInterface
{
    public function summarize(int $tenantId, ?int $branchId, int $perPage): LengthAwarePaginator;
}
