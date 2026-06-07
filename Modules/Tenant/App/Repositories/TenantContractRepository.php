<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Modules\Tenant\App\Models\TenantContract;
use Prettus\Repository\Eloquent\BaseRepository;

class TenantContractRepository extends BaseRepository
{
    public function model()
    {
        return TenantContract::class;
    }

    /**
     * Get all contracts with filtering, relationships, and sorting.
     */
    public function getAll(array $filters = [], array $with = [], ?string $sortBy = null, string $sortDirection = 'desc')
    {
        $query = $this->model->filter($filters);

        if (! empty($with)) {
            $query->with($with);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get one contract by ID with relationships.
     */
    public function getOneById(int $id, array $with = [])
    {
        $query = $this->model->where('id', $id);

        if (! empty($with)) {
            $query->with($with);
        }

        return $query->first();
    }

    /**
     * Get contracts by tenant ID.
     */
    public function getByTenantId(int $tenantId, array $filters = [], array $with = [], ?string $sortBy = null, string $sortDirection = 'desc')
    {
        $query = $this->model->forTenant($tenantId);

        if (! empty($filters)) {
            $query->filter($filters);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Create a new contract.
     */
    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    /**
     * Update a contract.
     */
    public function updateOne(array $data, int $id)
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    /**
     * Delete a contract.
     */
    public function deleteOne(int $id)
    {
        $model = $this->model->findOrFail($id);

        return $model->delete();
    }
}
