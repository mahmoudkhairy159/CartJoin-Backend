<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Shipping\App\Models\Shipment;

interface ShipmentRepositoryInterface extends CrudRepositoryInterface
{
    public function assertShippingMethod(int $tenantId, mixed $methodId): void;

    public function lockParcelCreation(int $tenantId, int $orderId, ?int $vendorId = null): void;

    public function findCreation(int $tenantId, int $orderId, string $key, ?int $vendorId = null): ?Shipment;

    public function lockExisting(int $tenantId, int $id, ?int $vendorId = null): Shipment;

    public function findOneForTenant(int $tenantId, int $id): ?Shipment;

    public function restrictStaffBranches(Builder $query, int $tenantId): Builder;

    public function findOneForVendor(int $tenantId, int $vendorId, int $id): ?Shipment;

    public function lockUserOrder(int $userId, int $orderId): void;

    public function requiredQuantity(int $tenantId, int $orderId): int;

    public function listForOrder(int $orderId): Collection;

    public function findForUser(int $userId, int $shipmentId): ?Shipment;

    public function create(array $data): Shipment;
}
