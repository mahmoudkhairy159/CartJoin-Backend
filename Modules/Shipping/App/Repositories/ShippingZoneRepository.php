<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Contracts\ShippingZoneRepositoryInterface;
use Modules\Shipping\App\Models\ShippingZone;

class ShippingZoneRepository extends CustomBaseRepository implements ShippingZoneRepositoryInterface
{
    public function model(): string
    {
        return ShippingZone::class;
    }

    /**
     * Shipping zones have no file uploads.
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Tenant-scoped single zone with regions + methods eager-loaded.
     */
    public function findOneForTenant(int $tenantId, int $id): ?ShippingZone
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->with(['regions.regionable', 'methods'])
            ->first();
    }

    /**
     * Whether a zone id belongs to the tenant (Principle I — wrong-tenant looks
     * like not-found). Used by ShippingMethodService's zone-ownership gate.
     */
    public function existsForTenant(int $tenantId, int $zoneId): bool
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $zoneId)
            ->exists();
    }

    /**
     * Resolve the first active zone for a tenant matching a region (morph alias
     * + region id), lowest sort_order first. Used by the calculator's zone
     * resolution (city → state → country fallback).
     */
    public function resolveZoneForRegion(int $tenantId, string $regionAlias, int $regionId): ?ShippingZone
    {
        return $this->model
            ->where('is_active', 1)
            ->where('tenant_id', $tenantId)
            ->whereHas('regions', function ($q) use ($regionAlias, $regionId): void {
                $q->where('regionable_type', $regionAlias)
                    ->where('regionable_id', $regionId);
            })
            ->orderBy('sort_order')
            ->first();
    }
}
