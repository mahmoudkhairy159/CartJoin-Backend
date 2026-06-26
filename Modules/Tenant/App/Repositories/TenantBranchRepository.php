<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Models\TenantBranch;

class TenantBranchRepository extends CustomBaseRepository
{
    /**
     * {@inheritdoc}
     */
    public function model(): string
    {
        return TenantBranch::class;
    }

    /**
     * Branches have no file uploads today — opt out of the base's
     * automatic file resolution on create/update/delete.
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Tenant-scoped query builder for branches.
     *
     * Explicit tenant WHERE is required because there is no global tenant
     * scope yet (see Feature 001). Returns an unexecuted Builder so the
     * service can paginate.
     */
    public function getByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);

        $this->applyQueryOptions($query, $with, $selected, $withCount);
        $this->applySorting($query, $sortBy, $sortDirection);

        return $query;
    }

    /**
     * Branch row count for export estimation.
     */
    public function getTenantBranchesCountForExport(array $filters = []): int
    {
        if (! empty($filters)) {
            return $this->model->filter($filters)->count();
        }

        return $this->model->newQuery()->count();
    }

    /**
     * Find a single branch scoped to a tenant, with optional relations.
     *
     * Returns null when the branch does not exist or belongs to a different
     * tenant — callers report this as 404 to preserve tenant isolation.
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('tenant_id', $tenantId)->where('id', $id);
        $this->applyQueryOptions($query, $with, $selected, $withCount);

        return $query->first();
    }
}
