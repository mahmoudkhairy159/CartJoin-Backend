<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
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
            ->with(['regions.regionable', 'methods' => fn ($methods) => $methods->where('tenant_id', $tenantId)])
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

    public function zonePage(int $tenantId, array $filters): LengthAwarePaginator
    {
        return $this->getAll(filters: [...$filters, 'tenantId' => $tenantId], with: ['regions.regionable'])
            ->where('shipping_zones.tenant_id', $tenantId)->paginate(15);
    }

    public function createZone(int $tenantId, array $data): ShippingZone
    {
        $zone = $this->createOne([...$data, 'tenant_id' => $tenantId]);
        if (! $zone instanceof ShippingZone) {
            throw new \RuntimeException('Failed to persist ShippingZone.');
        }

        return $zone;
    }

    public function lockZone(int $tenantId, int $id): ?ShippingZone
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->whereKey($id)->lockForUpdate()->first();
    }

    public function updateZone(ShippingZone $zone, array $changes): bool
    {
        unset($changes['tenant_id']);

        return $zone->update($changes);
    }

    public function deleteZone(ShippingZone $zone): bool
    {
        return (bool) $zone->delete();
    }

    public function replaceRegions(ShippingZone $zone, array $regions): void
    {
        // Region rows inherit ownership from the zone and have no tenant_id column.
        $zone->regions()->delete();
        $rows = array_map(fn (array $region) => [
            'shipping_zone_id' => $zone->id,
            'regionable_type' => $region['regionable_type'],
            'regionable_id' => (int) $region['regionable_id'],
        ], $regions);
        if ($rows !== [] && ! DB::table('shipping_zone_regions')->insert($rows)) {
            throw new \RuntimeException('Failed to persist shipping zone regions.');
        }
    }

    /** ISO-2 code or (translated) country name → id. */
    public function countryIdFrom(string $codeOrName): ?int
    {
        if ($codeOrName === '') {
            return null;
        }

        return Country::query()
            ->where('code', strtoupper($codeOrName))
            ->orWhereHas('translations', fn ($q) => $q->where('name', $codeOrName))
            ->value('id');
    }

    /** Translated state name within a country → id. */
    public function stateIdFrom(int $countryId, string $name): ?int
    {
        if ($name === '') {
            return null;
        }

        return State::query()
            ->where('country_id', $countryId)
            ->whereHas('translations', fn ($q) => $q->where('name', $name))
            ->value('id');
    }

    /** Translated city name within a state → id. */
    public function cityIdFrom(int $stateId, string $name): ?int
    {
        if ($name === '') {
            return null;
        }

        return City::query()
            ->where('state_id', $stateId)
            ->whereHas('translations', fn ($q) => $q->where('name', $name))
            ->value('id');
    }
}
