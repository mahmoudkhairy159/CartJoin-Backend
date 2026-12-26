<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Support\Collection;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\Shipping\App\Models\Shipment;

interface ShipmentLabelRepositoryInterface
{
    public function lockShipmentForWrite(int $tenantId, int $shipmentId, int $providerId): Shipment;

    public function findShipment(int $tenantId, int $shipmentId): Shipment;

    public function availableProviders(int $tenantId, bool $vendorOnly): Collection;

    public function deleteScopedLabel(int $tenantId, int $shipmentId, int $id): void;

    public function existingProviderLabel(int $tenantId, int $shipmentId, int $providerId): ?ShipmentLabel;

    public function vendorApproved(int $tenantId, int $vendorId): bool;

    public function vendorOwnsShipment(int $tenantId, int $vendorId, int $shipmentId): bool;

    public function vendorLabelPurchaseEnabled(int $tenantId, int $providerId): bool;

    public function provider(int $providerId): ?ShippingProvider;

    public function storeManualLabel(array $data): ShipmentLabel;

    public function storeCarrierLabel(array $data): ShipmentLabel;

    public function listForShipment(int $tenantId, int $shipmentId): Collection;

    public function listForVendorShipment(int $tenantId, int $shipmentId, int $vendorId): Collection;

    public function findOneForTenant(int $tenantId, int $id): ?ShipmentLabel;
}
