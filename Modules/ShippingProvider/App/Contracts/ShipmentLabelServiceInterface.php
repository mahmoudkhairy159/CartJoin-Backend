<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;

interface ShipmentLabelServiceInterface extends BaseServiceInterface
{
    public function availableProvidersForShipment(int $tenantId, int $shipmentId, ?int $vendorId = null): Collection;

    public function deleteForShipment(int $tenantId, int $shipmentId, int $id): void;

    public function listForShipment(int $tenantId, int $shipmentId): Collection;

    public function createForShipment(int $tenantId, int $shipmentId, array $data): ShipmentLabel;

    public function findOneForTenant(int $tenantId, int $id): ShipmentLabel;

    /**
     * Vendor-portal label creation (REQ-048-001). Dual-scoped:
     * tenant_id + vendor_id, with the tenant↔vendor link approved and the
     * per-provider vendor_label_purchase_enabled policy flag on. The carrier
     * adapter is attempted first (REQ-048-002), falling back to a manual
     * upload when no adapter is available.
     */
    public function listForVendor(int $tenantId, int $vendorId, int $shipmentId): Collection;

    public function createForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): ShipmentLabel;
}
