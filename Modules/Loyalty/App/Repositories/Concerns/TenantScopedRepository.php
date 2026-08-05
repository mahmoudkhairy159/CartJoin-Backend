<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

/**
 * Centralized tenant scoping. Manual filters live here so a future global
 * tenant scope (BelongsToTenant / stancl/tenancy) can replace this single
 * layer without rewriting every service. Constitution Principle I + the
 * tenant-isolation mandate.
 */
abstract class TenantScopedRepository extends CustomBaseRepository
{
    /**
     * Begin a query scoped to a single tenant.
     */
    public function queryForTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }

    /**
     * Find a record by its public id within a tenant; optionally lock the row.
     * Subclasses may override to narrow the return type to their own model.
     */
    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?object
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }
}
