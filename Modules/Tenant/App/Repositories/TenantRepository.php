<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Models\Tenant;

class TenantRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Tenant::class;
    }

    /**
     * Find admin by code
     */
    public function existsById(int $id): bool
    {
        return $this->model->newQuery()->where('id', $id)->exists();
    }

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

    public function toggleIsActive(int $id): bool
    {
        $tenant = $this->model->findOrFail($id);
        $tenant->is_active = $tenant->is_active == 1 ? 0 : 1;

        return (bool) $tenant->save();
    }
}
