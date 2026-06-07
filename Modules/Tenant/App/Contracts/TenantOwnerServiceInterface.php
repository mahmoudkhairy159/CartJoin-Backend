<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\Tenant\App\Models\TenantOwner;
use Illuminate\Support\Collection;

interface TenantOwnerServiceInterface
{
    /**
     * Sync tenant owners (create or update).
     *
     * @param int $tenantId
     * @param array $owners
     * @param array $deletedOwners
     * @return Collection
     */
    public function syncTenantOwners(int $tenantId, array $owners, array $deletedOwners = []): Collection;

    /**
     * Create a single tenant owner.
     *
     * @param array $data
     * @return TenantOwner
     */
    public function create(array $data): TenantOwner;

    /**
     * Update a tenant owner.
     *
     * @param int $id
     * @param array $data
     * @return TenantOwner
     */
    public function update(int $id, array $data): TenantOwner;

    /**
     * Delete a tenant owner.
     *
     * @param int $id
     * @return bool
     */
    public function delete(int $id): bool;
}
