<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\ShippingRate;

class ShippingRateRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ShippingRate::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * All rates for a method in a tenant, ordered for matching.
     */
    public function listForMethod(int $tenantId, int $methodId): Collection
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('shipping_method_id', $methodId)
            ->orderBy('min_order_amount')
            ->get();
    }

    /**
     * Tenant-scoped single rate with its method eager-loaded.
     */
    public function findOneForTenant(int $tenantId, int $id): ?ShippingRate
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with(['shippingMethod'])
            ->first();
    }
}
