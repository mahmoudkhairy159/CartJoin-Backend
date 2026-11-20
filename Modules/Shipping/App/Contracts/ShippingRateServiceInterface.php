<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Shipping\App\Models\ShippingRate;

interface ShippingRateServiceInterface extends BaseServiceInterface
{
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15, ?string $sortBy = null, string $sortDirection = 'desc'): LengthAwarePaginator;

    /**
     * All rate rules for a method owned by the tenant.
     */
    public function listForMethod(int $tenantId, int $methodId): Collection;

    public function findOneForTenant(int $tenantId, int $id): ShippingRate;

    public function createForMethod(int $tenantId, int $methodId, array $data): ShippingRate;

    public function updateForTenant(int $tenantId, int $id, array $data): bool;

    public function deleteForTenant(int $tenantId, int $id): bool;
}
