<?php

namespace Modules\Tenant\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Tenant\App\Models\Tenant;
use Prettus\Repository\Eloquent\BaseRepository;

class TenantRepository extends BaseRepository
{
    public function model()
    {
        return Tenant::class;
    }

    /**
     * Get all tenants with filtering, relationships, and sorting
     *
     * @return Builder
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters);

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

    /**
     * Get one tenant by ID with relationships and field selection
     *
     * @return Tenant|null
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);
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

        return $query->first();
    }

    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    public function updateOne(array $data, $id)
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    public function deleteOne($id)
    {
        $model = $this->model->findOrFail($id);
        if ($model->image) {
            $this->model->deleteFile($model->image);
        }

        return $model->delete();
    }

    /**
     * Find admin by code
     */
    public function findByCode(string $code): ?Tenant
    {
        return $this->model
            ->where('code', $code)
            ->first();
    }

    /**
     * Get drivers count for export estimation
     */
    public function getTenantsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    public function toggleStatus(int $id)
    {
        $tenant = $this->model->findOrFail($id);
        $tenant->is_active = $tenant->is_active == 1 ? 0 : 1;

        return $tenant->save();
    }
}
