<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelRepositoryInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Vendor\App\Enums\TenantVendorStatus;

class ShipmentLabelRepository extends CustomBaseRepository implements ShipmentLabelRepositoryInterface
{
    public function model(): string
    {
        return ShipmentLabel::class;
    }

    public function lockShipmentForWrite(int $tenantId, int $shipmentId, int $providerId): Shipment
    {
        $shipment = $this->lockParcel($tenantId, $shipmentId, true);
        $enabled = TenantShippingProvider::query()->where('tenant_id', $tenantId)->where('provider_id', $providerId)->where('is_active', 1)->whereHas('provider', fn ($q) => $q->where('status', 1))->exists();
        if (! $enabled) {
            throw new ModelNotFoundException;
        }

        return $shipment;
    }

    private function lockParcel(int $tenantId, int $shipmentId, bool $excludeVoided = false): Shipment
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
        $reference = Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->firstOrFail();
        if (! DB::table('orders')->where('tenant_id', $tenantId)->where('id', $reference->order_id)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }

        return Shipment::with('order')->where('tenant_id', $tenantId)->where('order_id', $reference->order_id)
            ->whereKey($shipmentId)->when($excludeVoided, fn ($q) => $q->whereNull('voided_at'))->lockForUpdate()->firstOrFail();
    }

    public function findShipment(int $tenantId, int $shipmentId): Shipment
    {
        return Shipment::query()->where('tenant_id', $tenantId)->whereKey($shipmentId)->firstOrFail();
    }

    public function availableProviders(int $tenantId, bool $vendorOnly): Collection
    {
        return ShippingProvider::query()->where('status', 1)
            ->whereHas('tenantBindings', function ($query) use ($tenantId, $vendorOnly): void {
                $query->where('tenant_id', $tenantId)->where('is_active', 1);
                if ($vendorOnly) {
                    $query->where('vendor_label_purchase_enabled', 1);
                }
            })->orderBy('name')->get(['id', 'name', 'code']);
    }

    public function deleteScopedLabel(int $tenantId, int $shipmentId, int $id): void
    {
        $this->lockParcel($tenantId, $shipmentId);
        $label = $this->model->newQuery()->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)->whereKey($id)->lockForUpdate()->firstOrFail();
        if (DB::table('shipping_webhook_receipts')->where('tenant_id', $tenantId)->where('shipment_id', $shipmentId)->where('provider_id', $label->provider_id)->exists()) {
            throw ValidationException::withMessages(['label' => __('shippingprovider::app.label-has-evidence')]);
        }
        // Retain the private object as evidence; deleting a row is not a remote booking cancellation.
        $label->delete();
    }

    public function existingProviderLabel(int $tenantId, int $shipmentId, int $providerId): ?ShipmentLabel
    {
        return $this->scopeForShipment($tenantId, $shipmentId)
            ->where('provider_id', $providerId)
            ->with('provider')
            ->latest('id')
            ->first();
    }

    public function vendorApproved(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->exists();
    }

    public function vendorOwnsShipment(int $tenantId, int $vendorId, int $shipmentId): bool
    {
        return DB::table('shipments')
            ->where('id', $shipmentId)
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->exists();
    }

    public function vendorLabelPurchaseEnabled(int $tenantId, int $providerId): bool
    {
        return TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->where('vendor_label_purchase_enabled', 1)
            ->exists();
    }

    public function provider(int $providerId): ?ShippingProvider
    {
        return ShippingProvider::find($providerId);
    }

    public function storeManualLabel(array $data): ShipmentLabel
    {
        $label = $this->createOne($data);
        if (! $label) {
            throw new \RuntimeException(__('basemodule::app.create-failed'));
        }

        return $label->load('provider');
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
