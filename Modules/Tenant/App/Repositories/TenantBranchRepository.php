<?php

namespace Modules\Tenant\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Models\TenantBranch;

class TenantBranchRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantBranch::class;
    }

    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);
        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }
        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }
        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    public function getTenantBranchesCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }
}
