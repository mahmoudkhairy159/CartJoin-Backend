<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;

interface TenantRoleServiceInterface extends BaseServiceInterface
{
    public function detailForTenant(int $tenantId, int $roleId): TenantRole;

    public function getAllWithoutPagination(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Collection;

    /**
     * GAP-001: an optional acting tenant admin enforces the grant-ceiling
     * policy (a tenant admin cannot grant a permission it does not hold).
     * Null = the caller is a cross-tenant surface (Platform Admin) by design
     * and is exempt from the ceiling.
     */
    public function createOne(array $data, ?TenantAdmin $actingAdmin = null): TenantRole;

    /**
     * GAP-001: an optional $tenantId enforces tenant ownership at the Service
     * layer (defense-in-depth) — when passed, a cross-tenant id throws
     * not-found instead of mutating another tenant's role. Null = the caller
     * is a cross-tenant surface (Platform Admin) by design.
     */
    public function updateOne(array $data, int $id, ?int $tenantId = null, ?TenantAdmin $actingAdmin = null): bool;

    public function deleteOne(int $id, ?int $tenantId = null, ?TenantAdmin $actingAdmin = null): bool;
}
