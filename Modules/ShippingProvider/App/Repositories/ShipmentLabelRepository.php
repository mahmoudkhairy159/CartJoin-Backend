<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

class ShipmentLabelRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ShipmentLabel::class;
    }

    public function lockShipmentForWrite(int $tenantId, int $shipmentId, int $providerId): void
    {
        Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->lockForUpdate()->firstOrFail();
        $enabled = TenantShippingProvider::query()->where('tenant_id', $tenantId)->where('provider_id', $providerId)->where('is_active', 1)->whereHas('provider', fn ($q) => $q->where('status', 1))->exists();
        if (! $enabled) {
            throw new ModelNotFoundException;
        }
    }

    public function storeCarrierLabel(array $data): ShipmentLabel
    {
        return $this->model->newQuery()->firstOrCreate([
            'tenant_id' => $data['tenant_id'], 'shipment_id' => $data['shipment_id'], 'provider_id' => $data['provider_id'], 'tracking_number' => $data['tracking_number'],
        ], ['label_path' => $data['label_path']]);
    }

    /**
     * Map request input → model attribute for label uploads.
     */
    protected function fileFields(): array
    {
        return ['label' => 'label_path'];
    }

    /**
     * All labels for a shipment in a tenant, newest first, with the provider
     * relation eager-loaded. (Tenant-scoped list path.)
     */
    public function listForShipment(int $tenantId, int $shipmentId): Collection
    {
        return $this->scopeForShipment($tenantId, $shipmentId)
            ->with('provider')
            ->latest('id')
            ->get();
    }

    /**
     * Labels for a shipment restricted to a vendor's sub-order: the shipment's
     * own vendor_id must match. (Vendor dual-scoped list path — REQ-048-001.)
     */
    public function listForVendorShipment(int $tenantId, int $shipmentId, int $vendorId): Collection
    {
        return $this->scopeForShipment($tenantId, $shipmentId)
            ->whereHas('shipment', function (Builder $q) use ($vendorId): void {
                $q->where('vendor_id', $vendorId);
            })
            ->with('provider')
            ->latest('id')
            ->get();
    }

    /**
     * A single label by id within a tenant, or null. (Tenant-scoped find path;
     * the caller maps a null to the not-found response.)
     */
    public function findOneForTenant(int $tenantId, int $id): ?ShipmentLabel
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();
    }

    /**
     * Base tenant + shipment scope shared by both list methods.
     */
    protected function scopeForShipment(int $tenantId, int $shipmentId): Builder
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('shipment_id', $shipmentId);
    }
}
