<?php

namespace Modules\Tenant\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\TenantBranch;
use Prettus\Repository\Eloquent\BaseRepository;

class TenantBranchRepository extends BaseRepository
{
    public function model()
    {
        return TenantBranch::class;
    }
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters);
        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }
        // Apply withCount
        if (!empty($withCount)) {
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
    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);
        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }
        // Apply withCount
        if (!empty($withCount)) {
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

    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);

        // Apply field selection
        if (!empty($selected)) {
            $query->select($selected);
        }
        // Apply relationships
        if (!empty($with)) {
            $query->with($with);
        }
        // Apply withCount
        if (!empty($withCount)) {
            $query->withCount($withCount);
        }

        return $query->first();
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
