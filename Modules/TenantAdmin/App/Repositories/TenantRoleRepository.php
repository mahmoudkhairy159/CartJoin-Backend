<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Contracts\TenantRoleRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantRole;

class TenantRoleRepository extends CustomBaseRepository implements TenantRoleRepositoryInterface
{
    public function model(): string
    {
        return TenantRole::class;
    }

    public function usesName(int $tenantId, string $locale, string $name, ?int $exceptId = null): bool
    {
        return TenantRole::query()->where('tenant_id', $tenantId)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->whereHas('translations', fn ($query) => $query->where('locale', $locale)->where('name', $name))
            ->exists();
    }

    public function detailForTenant(int $tenantId, int $roleId): TenantRole
    {
        return TenantRole::query()
            ->where('tenant_id', $tenantId)
            ->with('translations')
            ->withCount(['tenantAdmins' => fn ($query) => $query->where('tenant_id', $tenantId)])
            ->findOrFail($roleId);
    }

    public function lockForTenant(int $tenantId, int $roleId): TenantRole
    {
        return TenantRole::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($roleId);
    }

    public function assignedToOwner(TenantRole $role): bool
    {
        return $role->tenantAdmins()->where('tenant_id', $role->tenant_id)->where('is_owner', 1)->exists();
    }

    public function assignmentCount(TenantRole $role): int
    {
        return $role->tenantAdmins()->count();
    }
}
