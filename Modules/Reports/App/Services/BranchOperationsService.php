<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Reports\App\Contracts\BranchOperationsInterface;
use Modules\Reports\App\Contracts\BranchOperationsRepositoryInterface;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;

final readonly class BranchOperationsService implements BranchOperationsInterface
{
    public function __construct(private BranchOperationsRepositoryInterface $repository, private BranchStaffAccessInterface $access) {}

    public function summarize(int $tenantId, ?int $branchId, int $perPage): LengthAwarePaginator
    {
        return $this->repository->operations($tenantId, $this->access->currentBranchIds($tenantId), $branchId, $perPage);
    }
}
