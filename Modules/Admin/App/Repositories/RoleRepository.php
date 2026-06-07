<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Modules\Admin\App\Models\Role;
use Prettus\Repository\Eloquent\BaseRepository;

class RoleRepository extends BaseRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model(): string
    {
        return Role::class;
    }





    /**
     * Get filtered admins with pagination
     *
     * @param array $filters
     * @param array $with
     * @param array $selected
     * @param string|null $sortBy
     * @param string $sortDirection
     * @param array $withCount
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = []): \Illuminate\Database\Eloquent\Builder
    {
        $query = $this->model->filter($filters);
        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }
    /**
     * Get one role by ID with relationships and field selection
     *
     * @param int $id
     * @param array $with
     * @param array $selected
     * @param array $withCount
     * @return Role|null
     */
    public function getOneById(int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);
        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->first();
    }


    /**
     * Find role by name
     *
     * @param string $name
     * @return Role|null
     */
    public function findByName(string $name): ?Role
    {
        return $this->findWhere(['name' => $name])->first();
    }

    private function applyQueryOptions($query, array $with, array $selected, array $withCount): void
    {
        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if (! empty($selected)) {
            $query->select($selected);
        }
    }

    private function applySorting($query, ?string $sortBy, string $sortDirection): void
    {
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);

            return;
        }

        $query->orderBy('created_at', $sortDirection);
    }
}
