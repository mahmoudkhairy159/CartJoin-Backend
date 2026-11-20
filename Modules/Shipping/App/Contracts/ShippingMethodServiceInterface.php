<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Shipping\App\Models\ShippingMethod;

interface ShippingMethodServiceInterface extends BaseServiceInterface
{
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, ?string $sortBy = null, string $sortDirection = 'desc'): LengthAwarePaginator;

    /**
     * All methods belonging to a zone owned by the tenant.
     */
    public function listForZone(int $tenantId, int $zoneId): Collection;

    public function findOneForTenant(int $tenantId, int $id): ShippingMethod;

    /**
     * Create a method under a zone owned by the tenant.
     */
    public function createForZone(int $tenantId, int $zoneId, array $data): ShippingMethod;

    public function updateForTenant(int $tenantId, int $id, array $data): bool;

    public function deleteForTenant(int $tenantId, int $id): bool;
}
