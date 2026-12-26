<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\TenantVendorTransition;

interface TenantVendorRepositoryInterface extends CrudRepositoryInterface
{
    public function lockForUpdateById(int $id): ?TenantVendor;

    public function isApproved(int $tenantId, int $vendorId): bool;

    public function lockTenant(int $tenantId): void;

    public function lockAndCountApproved(int $tenantId, int $limit): int;

    public function recordTransition(
        TenantVendor $association,
        ?TenantVendorStatus $fromStatus,
        TenantVendorStatus $toStatus,
        TenantVendorActorType $actorType,
        ?int $actorId,
        ?string $reason
    ): TenantVendorTransition;

    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc'
    ): Builder;

    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?TenantVendor;

    public function listApprovedByVendorId(int $vendorId, int $perPage): LengthAwarePaginator;

    public function findApprovedWorkspace(int $vendorId, int $tenantId): ?TenantVendor;

    public function updateAssociation(TenantVendor $record, array $changes): void;
}
