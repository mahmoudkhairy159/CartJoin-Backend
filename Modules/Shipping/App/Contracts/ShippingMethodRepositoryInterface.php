<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Shipping\App\Models\ShippingMethod;
use Modules\Shipping\App\Models\ShippingZone;

interface ShippingMethodRepositoryInterface extends CrudRepositoryInterface
{
    public function listForZone(int $tenantId, int $zoneId): Collection;

    public function findOneForTenant(int $tenantId, int $id): ?ShippingMethod;

    public function existsForTenant(int $tenantId, int $methodId): bool;

    public function methodPage(int $tenantId, array $filters, int $perPage, ?string $sortBy, string $sortDirection): LengthAwarePaginator;

    public function createMethod(int $tenantId, int $zoneId, array $data): ShippingMethod;

    public function updateMethod(ShippingMethod $method, array $changes): bool;

    public function deleteMethod(ShippingMethod $method): bool;

    public function activeForZone(ShippingZone $zone): iterable;

    public function ratesForQuote(ShippingMethod $method): Collection;

    public function weightInputs(Cart $cart): Collection;
}
