<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Models\TenantVendor;

class TenantVendorRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantVendor::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * Scope the query to a single tenant (Constitution Principle I analogue).
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc'
    ): Builder {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find a tenant-vendor association scoped to a tenant.
     * Returns null for cross-tenant access (mapped to 404, never 403).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?TenantVendor
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    public function getTenantVendorsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }
}
