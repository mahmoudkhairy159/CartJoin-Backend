<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Shipping\App\Models\ShippingZone;

interface ShippingZoneRepositoryInterface extends CrudRepositoryInterface
{
    public function findOneForTenant(int $tenantId, int $id): ?ShippingZone;

    public function existsForTenant(int $tenantId, int $zoneId): bool;

    public function resolveZoneForRegion(int $tenantId, string $regionAlias, int $regionId): ?ShippingZone;

    public function zonePage(int $tenantId, array $filters): LengthAwarePaginator;

    public function createZone(int $tenantId, array $data): ShippingZone;

    public function lockZone(int $tenantId, int $id): ?ShippingZone;

    public function updateZone(ShippingZone $zone, array $changes): bool;

    public function deleteZone(ShippingZone $zone): bool;

    public function replaceRegions(ShippingZone $zone, array $regions): void;

    public function countryIdFrom(string $codeOrName): ?int;

    public function stateIdFrom(int $countryId, string $name): ?int;

    public function cityIdFrom(int $stateId, string $name): ?int;
}
