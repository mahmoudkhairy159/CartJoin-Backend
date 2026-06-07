<?php

namespace Modules\Maintenance\App\Repositories;

use Modules\Maintenance\App\Models\FuelBrand;
use Prettus\Repository\Eloquent\BaseRepository;

class FuelBrandRepository extends BaseRepository
{
    public function model()
    {
        return FuelBrand::class;
    }

    /**
     * Get all fuel brands with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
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
     * Get one fuel brand by ID with relationships and field selection
     *
     * @return FuelBrand|null
     */
    public function getOneById(
        int $id,
        array $with = [],
        array $selected = [],
        array $withCount = []
    ) {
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

    /**
     * Create a new fuel brand
     */
    public function createOne(array $data)
    {
        return $this->model->create($data);
    }

    /**
     * Update a fuel brand
     */
    public function updateOne(array $data, int $id): bool
    {
        $model = $this->model->findOrFail($id);

        return $model->update($data);
    }

    /**
     * Delete a fuel brand
     */
    public function deleteOne(int $id): bool
    {
        $model = $this->model->findOrFail($id);

        return $model->delete();
    }

    /**
     * Get fuel brands by status
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getByStatus(
        int $status,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->where('status', $status)->filter($filters);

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
     * Get fuel brands count for export estimation
     */
    public function getFuelBrandsCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $query->filter($filters);
        }

        return $query->count();
    }
}

