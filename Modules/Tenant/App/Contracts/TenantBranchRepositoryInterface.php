<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\TenantBranch;

interface TenantBranchRepositoryInterface extends CrudRepositoryInterface
{
    public function getByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder;

    public function getTenantBranchesCountForExport(array $filters = []): int;

    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = [], ?TenantBranchStatus $status = null): ?TenantBranch;

    public function lifecycleBranch(int $id, ?int $tenantId, bool $lock = false): TenantBranch;

    public function lockTenant(int $tenantId): void;

    public function assertNamesAvailable(int $tenantId, array $translations, ?int $excludingId = null): void;

    public function clearDefaultBranch(int $tenantId, int $branchId): void;

    public function dependencies(TenantBranch $branch): array;

    public function forPlatformExport(string $publicId): Builder;

    public function storeAddress(TenantBranch $branch, array $values): void;

    public function saveTransition(TenantBranch $branch): void;

    public function deleteBranch(TenantBranch $branch): bool;
}
