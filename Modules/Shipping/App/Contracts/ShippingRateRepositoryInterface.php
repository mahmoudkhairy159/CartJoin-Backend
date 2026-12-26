<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingRate;

interface ShippingRateRepositoryInterface extends CrudRepositoryInterface
{
    public function lockMethod(int $tenantId, int $methodId): ShippingMethod;

    public function listForMethod(int $tenantId, int $methodId): Collection;

    public function findOneForTenant(int $tenantId, int $id): ?ShippingRate;

    public function ratePage(int $tenantId, array $filters, int $perPage, ?string $sortBy, string $sortDirection): LengthAwarePaginator;

    public function createRate(ShippingMethod $method, array $data): ShippingRate;

    public function saveRate(ShippingRate $rate): bool;

    public function deleteRate(ShippingRate $rate): bool;
}
