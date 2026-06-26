<?php

namespace Modules\TenantAdmin\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Models\TenantRole;

class TenantRoleRepository extends CustomBaseRepository
{
    public function model(): string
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
