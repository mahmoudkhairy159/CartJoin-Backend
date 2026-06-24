<?php

namespace Modules\Tenant\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Models\Tenant;

class TenantRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Tenant::class;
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

    public function toggleIsActive(int $id): bool
    {
        $tenant = $this->model->findOrFail($id);
        $tenant->is_active = $tenant->is_active == 1 ? 0 : 1;

        return (bool) $tenant->save();
    }
}
