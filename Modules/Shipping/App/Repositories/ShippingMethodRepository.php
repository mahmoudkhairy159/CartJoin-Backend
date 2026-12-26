<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Contracts\ShippingMethodRepositoryInterface;
use Modules\Shipping\App\Models\ShippingMethod;

class ShippingMethodRepository extends CustomBaseRepository implements ShippingMethodRepositoryInterface
{
    public function model(): string
    {
        return ShippingMethod::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * All methods for a zone in a tenant, ordered for display.
     */
    public function listForZone(int $tenantId, int $zoneId): Collection
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('shipping_zone_id', $zoneId)
            ->with('translations')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Tenant-scoped single method with zone + rates eager-loaded.
     */
    public function findOneForTenant(int $tenantId, int $id): ?ShippingMethod
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with(['translations', 'shippingZone.translations', 'rates'])
            ->first();
    }

    /**
     * Whether a method id belongs to the tenant (Principle I — wrong-tenant
     * looks like not-found). Used by ShippingRateService's method-ownership gate.
     */
    public function existsForTenant(int $tenantId, int $methodId): bool
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $methodId)
            ->exists();
    }
}
