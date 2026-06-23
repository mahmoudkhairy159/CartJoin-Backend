<?php

namespace Modules\Tenant\App\Repositories;

use Modules\Tenant\App\Models\TenantRole;
use Prettus\Repository\Eloquent\BaseRepository;

class TenantRoleRepository extends BaseRepository
{
    public function model()
    {
        return TenantRole::class;
    }

    public function getAll(
        array $filters = [],
        array $with = [],
        array $selected = ['*'],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ) {
        $query = $this->model->filter($filters);

        if (! empty($with)) {
            $query = $query->with($with);
        }

        if (! empty($selected)) {
            $query = $query->select($selected);
        }

        if (! empty($sortBy)) {
            $query = $query->orderBy($sortBy, $sortDirection);
        }

        if (! empty($withCount)) {
            $query = $query->withCount($withCount);
        }

        return $query;
    }
}
