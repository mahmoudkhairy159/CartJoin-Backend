<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Shipping\App\Models\ShippingMethod;

interface ShippingMethodRepositoryInterface extends CrudRepositoryInterface
{
    public function listForZone(int $tenantId, int $zoneId): Collection;

    public function findOneForTenant(int $tenantId, int $id): ?ShippingMethod;

    public function existsForTenant(int $tenantId, int $methodId): bool;
}
