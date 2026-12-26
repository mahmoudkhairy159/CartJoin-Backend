<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;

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

    public function identityMatches(string $identity, int $tenantId): Builder;

    public function findByEmailAndTenant(string $email, int $tenantId): ?TenantAdmin;

    public function clearOwners(int $tenantId): void;

    public function setOwners(int $tenantId, array $ownerIds): void;

    public function updatePassword(TenantAdmin $tenantAdmin, string $password): bool;

    public function deleteTenantAdminAccount(int $id): bool;

    public function restoreTenantAdminAccount(int $id): TenantAdmin;
}
