<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\TenantAdmin\App\Models\TenantAdmin;

interface BranchStaffAccessRepositoryInterface
{
    public function lockTenant(int $tenantId): void;

    public function staff(int $tenantId, int $staffId, bool $lock = false): TenantAdmin;

    public function assigned(int $tenantId, int $staffId): array;

    public function assignable(int $tenantId, array $ids): bool;

    public function replace(TenantAdmin $staff, bool $restricted, array $branchIds): void;
}
