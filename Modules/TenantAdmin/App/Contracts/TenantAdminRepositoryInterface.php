<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;

interface TenantAdminRepositoryInterface extends CrudRepositoryInterface
{
    public function lockEligibleStaff(int $tenantId, int $id): ?TenantAdmin;

    public function clearContactCodes(TenantAdmin $actor): void;

    public function workspaceId(int $id): int;

    public function updateProfile(TenantAdmin $actor, array $attributes): TenantAdmin;

    public function activeAdminsForTenant(int $tenantId): Collection;

    public function ownersForTenant(int $tenantId): Collection;

    public function getAllTenantAdmins(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): Builder;

    public function setTenantAdminFcmToken(array $data): bool;

    public function getTenantAdminsCountForExport(array $filters = []): int;

    public function findByIdentity(string $identity, int $tenantId): ?TenantAdmin;

    public function findByEmailAndTenant(string $email, int $tenantId): ?TenantAdmin;

    public function clearOwners(int $tenantId): void;

    public function setOwners(int $tenantId, array $ownerIds): void;

    public function updatePassword(TenantAdmin $tenantAdmin, string $password): bool;

    public function identityInUse(string $value, int $tenantId, ?int $exceptId = null): bool;

    public function lockTenants(int ...$tenantIds): void;

    public function tenantForOwnership(int $tenantId): Tenant;

    public function lockWorkspaceAdmin(int $tenantId, int $adminId): ?TenantAdmin;

    public function activePlatformAdmin(int $actorId): ?Admin;

    public function lockStaff(int $tenantId, int $id): TenantAdmin;

    public function lockOwnerIds(int $tenantId): array;

    public function hasAnotherOwner(TenantAdmin $admin): bool;

    public function saveAddress(TenantAdmin $admin, array $attributes): void;

    public function withAddress(TenantAdmin $admin): TenantAdmin;

    public function saveAccountState(TenantAdmin $admin, array $changes): void;

    public function rowsForExport(TenantAdminExportJob $job): Builder;
}
