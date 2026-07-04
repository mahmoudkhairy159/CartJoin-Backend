<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Shipping\App\Models\ShippingZone;

interface ShippingZoneServiceInterface extends BaseServiceInterface
{
    /**
     * Paginated list scoped to a tenant.
     */
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;

    /**
     * Find a zone owned by the tenant or fail (404 path).
     */
    public function findOneForTenant(int $tenantId, int $id): ShippingZone;

    /**
     * Create a zone for the tenant. Syncs the regions list atomically.
     *
     * @param  array  $data  name, is_active, sort_order, regions[]
     */
    public function createForTenant(int $tenantId, array $data): ShippingZone;

    /**
     * Update a zone owned by the tenant. Replaces the regions list.
     */
    public function updateForTenant(int $tenantId, int $id, array $data): bool;

    /**
     * Delete a zone owned by the tenant (cascades to regions/methods/rates).
     */
    public function deleteForTenant(int $tenantId, int $id): bool;
}
