<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\TenantAdmin\App\Models\TenantAdmin;

interface BranchStaffAccessInterface
{
    public function access(int $tenantId, int $staffId, TenantAdmin $actor): array;

    public function replace(int $tenantId, int $staffId, bool $restricted, array $branchIds, TenantAdmin $actor): array;

    public function validateAssignment(int $tenantId, TenantAdmin $actor, array $branchIds): array;

    /** @return list<int>|null Null indicates a tenant-wide actor. */
    public function currentBranchIds(int $tenantId): ?array;

    /** @return list<int>|null Null indicates a tenant-wide actor. */
    public function branchIdsForActor(TenantAdmin $actor): ?array;
}
