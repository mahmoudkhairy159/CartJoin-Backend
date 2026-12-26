<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    public function findOneForVendor(int $tenantId, int $vendorId, int $id): ?Shipment;

    public function lockUserOrder(int $userId, int $orderId): void;

    public function requiredQuantity(int $tenantId, int $orderId): int;

    public function listForOrder(int $orderId): Collection;

    public function findForUser(int $userId, int $shipmentId): ?Shipment;

    public function create(array $data): Shipment;

    public function parcelPage(int $tenantId, array $filters, ?int $vendorId = null): LengthAwarePaginator;

    public function buyerOwnsOrder(int $userId, int $orderId): bool;

    public function vendorOwnsOrder(int $tenantId, int $vendorId, int $orderId): bool;

    public function vendorApproved(int $tenantId, int $vendorId): bool;

    public function saveParcel(Shipment $shipment): void;

    public function currentParcel(Shipment $shipment): Shipment;

    public function parcelDetails(Shipment $shipment, ?int $vendorId = null): Shipment;
}
