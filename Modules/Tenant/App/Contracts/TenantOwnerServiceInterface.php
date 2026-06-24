<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Tenant\App\Models\TenantOwner;

interface TenantOwnerServiceInterface
{
    /**
     * Sync tenant owners (create or update).
     */
    public function syncTenantOwners(int $tenantId, array $owners, array $deletedOwners = []): Collection;

    /**
     * Create a single tenant owner.
     */
    public function create(array $data): TenantOwner;

    /**
     * Update a tenant owner.
     */
    public function update(int $id, array $data): TenantOwner;

    /**
     * Delete a tenant owner.
     */
    public function delete(int $id): bool;
}
