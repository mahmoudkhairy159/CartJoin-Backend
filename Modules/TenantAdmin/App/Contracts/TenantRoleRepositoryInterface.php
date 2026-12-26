<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantRole;

interface TenantRoleRepositoryInterface extends CrudRepositoryInterface
{
    public function detailForTenant(int $tenantId, int $roleId): TenantRole;

    public function usesName(int $tenantId, string $locale, string $name, ?int $exceptId = null): bool;

    public function lockForTenant(int $tenantId, int $roleId): TenantRole;

    public function assignedToOwner(TenantRole $role): bool;

    public function assignmentCount(TenantRole $role): int;
}
