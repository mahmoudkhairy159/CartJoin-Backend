<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Shipping\App\Models\ShippingZone;

interface ShippingZoneRepositoryInterface extends CrudRepositoryInterface
{
    public function findOneForTenant(int $tenantId, int $id): ?ShippingZone;

    public function existsForTenant(int $tenantId, int $zoneId): bool;

    public function resolveZoneForRegion(int $tenantId, string $regionAlias, int $regionId): ?ShippingZone;
}
