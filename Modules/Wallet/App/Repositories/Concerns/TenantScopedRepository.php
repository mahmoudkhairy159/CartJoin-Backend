<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

/**
 * Centralized manual tenant scoping (T030).
 *
 * Manual predicates live here so a future global tenant scope
 * (BelongsToTenant / stancl/tenancy) can replace this single layer without
 * rewriting every service. Constitution Principle I — tenant isolation is
 * absolute and tenant_id comes from resolved context only.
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

    /**
     * Lock a single tenant-owned row by its numeric id for update.
     */
    public function lockForTenantById(int $tenantId, int $id): ?object
    {
        return $this->queryForTenant($tenantId)
            ->whereKey($id)
            ->lockForUpdate()
            ->first();
    }

    /** Persist an already scoped and locked row without changing its owner. */
    protected function updateOwned(Model $record, array $changes): void
    {
        $record->fill($changes);
        if (! $record->exists || $record->isDirty(['tenant_id', $record->getKeyName()]) || ! $record->save()) {
            throw new \RuntimeException('Wallet record update was rejected.');
        }
    }
}
