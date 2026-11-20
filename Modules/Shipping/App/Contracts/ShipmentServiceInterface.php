<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;

interface ShipmentServiceInterface extends BaseServiceInterface
{
    // ---- Tenant-scoped ----
    public function listForTenant(int $tenantId, array $filters = []): LengthAwarePaginator;

    public function findOneForTenant(int $tenantId, int $id): Shipment;

    public function createForTenant(int $tenantId, array $data): Shipment;

    public function updateForTenant(int $tenantId, int $id, array $data): Shipment;

    public function addTracking(int $tenantId, int $shipmentId, array $data): Shipment;

    public function addEvent(int $tenantId, int $shipmentId, array $data): ShipmentEvent;

    public function deliveryExceptionCommand(int $tenantId, int $shipmentId, int $actorId, array $data): Shipment;

    // ---- Vendor-scoped (dual-scoped tenant_id + vendor_id) ----
    public function listForVendor(int $tenantId, int $vendorId, array $filters = []): LengthAwarePaginator;

    public function findOneForVendor(int $tenantId, int $vendorId, int $id): Shipment;

    /**
     * Vendor-created shipment. Verifies the vendor owns at least one order
     * item in the order; otherwise throws ModelNotFoundException (404 path,
     * Principle I — wrong-scope looks like not-found).
     */
    public function createForVendor(int $tenantId, int $vendorId, array $data): Shipment;

    public function addTrackingForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): Shipment;

    public function addEventForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): ShipmentEvent;

    // ---- User-scoped ----
    public function listForUserOrder(int $userId, int $orderId): Collection;

    public function progressForUserOrder(int $userId, int $orderId): array;

    public function findForUser(int $userId, int $shipmentId): Shipment;
}
