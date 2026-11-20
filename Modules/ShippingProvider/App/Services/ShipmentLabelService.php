<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Shipping\App\Contracts\CarrierLiveBookingReadInterface;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\ShippingProvider\App\Carriers\ManualCarrier;
use Modules\ShippingProvider\App\Carriers\TestCarrier;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Exceptions\VendorLabelPurchaseDisabledException;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\ShippingProvider\App\Repositories\ShipmentLabelRepository;
use Modules\Vendor\App\Enums\TenantVendorStatus;

class ShipmentLabelService extends BaseService implements ShipmentLabelServiceInterface
{
    public function __construct(
        private readonly ShipmentLabelRepository $labelRepository,
        private readonly CarrierInterface $defaultCarrier,
        private readonly ShipmentServiceInterface $shipments,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->labelRepository;
    }

    // ---------------------------------------------------------------------
    // Tenant-scoped
    // ---------------------------------------------------------------------

    public function availableProvidersForShipment(int $tenantId, int $shipmentId, ?int $vendorId = null): Collection
    {
        if ($vendorId !== null) {
            $this->ensureVendorApproved($tenantId, $vendorId);
            $this->ensureVendorOwnsShipment($tenantId, $vendorId, $shipmentId);
        }
        $shipment = $this->labelRepository->findShipment($tenantId, $shipmentId);
        if ($shipment->voided_at !== null) {
            return collect();
        }

        return $this->labelRepository->availableProviders($tenantId, $vendorId !== null)
            ->filter(fn ($provider) => $provider->code !== 'test' || (app()->environment(['local', 'testing']) && config('shippingprovider.test_adapter_enabled')))
            ->map(function ($provider): array {
                $carrier = $this->resolveCarrierForProvider((int) $provider->id, $provider);

                return ['id' => $provider->id, 'name' => $provider->name, 'code' => $provider->code,
                    'label_mode' => $carrier instanceof TestCarrier ? 'test' : ($carrier ? 'carrier' : 'manual'),
                    'is_test' => $carrier instanceof TestCarrier];
            })->values();
    }

    public function deleteForShipment(int $tenantId, int $shipmentId, int $id): void
    {
        DB::transaction(fn () => $this->labelRepository->deleteScopedLabel($tenantId, $shipmentId, $id));
    }

    public function listForShipment(int $tenantId, int $shipmentId): Collection
    {
        return $this->labelRepository->listForShipment($tenantId, $shipmentId);
    }

    /**
     * Explicit manual providers accept an uploaded label. Named adapters own
     * their generated label and tracking reference; uncertain bookings require
     * review rather than silently reporting a manual success.
     */
    public function createForShipment(int $tenantId, int $shipmentId, array $data): ShipmentLabel
    {
        return DB::transaction(function () use ($tenantId, $shipmentId, $data): ShipmentLabel {
            $shipment = $this->labelRepository->lockShipmentForWrite($tenantId, $shipmentId, (int) $data['provider_id']);
            abort_if(app(CarrierLiveBookingReadInterface::class)->forShipment($tenantId, $shipmentId), 409);
            if ($this->resolveCarrierForProvider((int) $data['provider_id'])) {
                $existing = $this->labelRepository->existingProviderLabel($tenantId, $shipmentId, (int) $data['provider_id']);
                if ($existing) {
                    if (! $shipment->tracking_number && $shipment->status->value < ShipmentStatus::DISPATCHED->value) {
                        $existing->loadMissing('provider');
                        $this->shipments->addTracking($tenantId, $shipmentId, [
                            'carrier' => $existing->provider?->name,
                            'tracking_number' => $existing->tracking_number,
                        ]);
                    }

                    return $existing;
                }
                if ($shipment->status->value >= ShipmentStatus::DISPATCHED->value
                    || $shipment->order?->status === OrderStatus::CANCELLED) {
                    throw ValidationException::withMessages(['label' => __('shippingprovider::app.booking-closed')]);
                }
            }
            $data['tenant_id'] = $tenantId;
            $data['shipment_id'] = $shipmentId;
            $carrierGenerated = $this->applyCarrierLabel($tenantId, $shipmentId, $data);
            if (! $carrierGenerated && empty($data['label_path']) && ! request()->hasFile('label')) {
                throw ValidationException::withMessages(['label' => __('shippingprovider::app.manual-label-required')]);
            }
            if ($carrierGenerated) {
                $provider = ShippingProvider::findOrFail((int) $data['provider_id']);
                $this->shipments->addTracking($tenantId, $shipmentId, [
                    'carrier' => $provider->name,
                    'tracking_number' => $data['tracking_number'],
                ]);
                $label = $this->labelRepository->storeCarrierLabel($data);
                $label->setRelation('provider', $provider);

                return $label;
            }

            return $this->labelRepository->createOne($data)
                ?? throw new \Exception(__('basemodule::app.create-failed'));
        });
    }

    /**
     * @throws \Exception when the label does not exist or is owned by another tenant.
     */
    public function findOneForTenant(int $tenantId, int $id): ShipmentLabel
    {
        $label = $this->labelRepository->findOneForTenant($tenantId, $id);

        if (! $label) {
            throw new \Exception(__('basemodule::app.not-found'));
        }

        return $label;
    }

    // ---------------------------------------------------------------------
    // Vendor-scoped (dual-scoped tenant_id + vendor_id) — REQ-048-001
    // ---------------------------------------------------------------------

    public function listForVendor(int $tenantId, int $vendorId, int $shipmentId): Collection
    {
        $this->ensureVendorApproved($tenantId, $vendorId);
        $this->ensureVendorOwnsShipment($tenantId, $vendorId, $shipmentId);

        return $this->labelRepository->listForVendorShipment($tenantId, $shipmentId, $vendorId);
    }

    public function createForVendor(int $tenantId, int $vendorId, int $shipmentId, array $data): ShipmentLabel
    {
        // Principle IV: the tenant↔vendor link must be approved (404 on miss).
        $this->ensureVendorApproved($tenantId, $vendorId);
        // Principle I: the shipment must belong to this vendor's sub-order in
        // this tenant (404 on miss — never 403, anti-enumeration).
        $this->ensureVendorOwnsShipment($tenantId, $vendorId, $shipmentId);
        // REQ-048-001 policy gate: the Tenant Admin must have explicitly opted
        // this provider into vendor label-purchase. Distinct from the
        // ownership/approval checks: a disabled flag is a policy decision, not
        // a not-found case, so it throws a dedicated exception (403-class).
        $this->ensureVendorLabelPurchaseEnabled($tenantId, (int) $data['provider_id']);

        return $this->createForShipment($tenantId, $shipmentId, $data);
    }

    // ---------------------------------------------------------------------
    // Carrier-adapter wiring — REQ-048-002
    // ---------------------------------------------------------------------

    /**
     * Resolve the tenant's enabled carrier for the request's provider and, when
     * a non-manual driver is bound, ask it to purchase the label — overwriting
     * any client-supplied label_path/tracking_number with the adapter's result.
     * When an explicit manual provider is selected the
     * payload is left untouched so the existing manual-upload path runs as-is.
     *
     * Reuses the named-binding resolution pattern already correct in
     * ShippingWebhookService::resolveCarrier() ("carrier.{code}" wins, falls
     * back to the default CarrierInterface binding).
     */
    protected function applyCarrierLabel(int $tenantId, int $shipmentId, array &$data): bool
    {
        $providerId = isset($data['provider_id']) ? (int) $data['provider_id'] : null;
        if (! $providerId) {
            return false;
        }

        // Only a *named* carrier driver (a real carrier like carrier.dhl) triggers
        // the adapter path. When no named binding exists, resolveCarrierForProvider
        // returns null and the manual-upload path runs unchanged — preserving
        // today's behavior exactly for the default ManualCarrier-only setup.
        $carrier = $this->resolveCarrierForProvider($providerId);

        if ($carrier) {
            try {
                $adapterLabel = $carrier->purchaseLabel(
                    $tenantId,
                    $shipmentId,
                    $providerId,
                    $data,
                );

                if ($adapterLabel) {
                    $data['label_path'] = $adapterLabel->label_path;
                    $data['tracking_number'] = $adapterLabel->tracking_number ?? ($data['tracking_number'] ?? null);

                    return true;
                }
            } catch (\Throwable $e) {
                if ($e instanceof ValidationException || $e instanceof ModelNotFoundException) {
                    throw $e;
                }
                report($e);
                // A timeout may follow a successful remote booking. Do not
                // fabricate a manual success or encourage a duplicate purchase.
                throw ValidationException::withMessages(['provider_id' => __('shippingprovider::app.carrier-review-required')]);
            }
        }

        return false;
    }

    /**
     * Resolve a *named* carrier driver for the provider ("carrier.{code}").
     * Returns null when no named binding exists — i.e. only the default
     * ManualCarrier would apply, in which case the caller skips the adapter
     * path and uses the manual upload. This is the adapter-first /
     * manual-provider decision point for REQ-048-002.
     */
    protected function resolveCarrierForProvider(int $providerId, ?ShippingProvider $provider = null): ?CarrierInterface
    {
        $provider ??= ShippingProvider::find($providerId);
        if (! $provider) {
            return null;
        }

        $namedBinding = "carrier.{$provider->code}";
        if (app()->bound($namedBinding)) {
            $driver = app($namedBinding);

            return $driver::class === ManualCarrier::class ? null : $driver;
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Vendor dual-scoping helpers (mirror Shipping's 047 pattern)
    // ---------------------------------------------------------------------

    /**
     * Constitution Principle IV: the (tenant_id, vendor_id) pair must have an
     * `approved` tenant_vendors link. `tenant_vendors.status` is a tinyint
     * enum — compared against TenantVendorStatus::APPROVED->value, never a
     * string literal. 404 on miss (anti-enumeration).
     *
     * @throws ModelNotFoundException when the vendor's link for the tenant is not approved.
     */
    protected function ensureVendorApproved(int $tenantId, int $vendorId): void
    {
        $approved = DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->exists();

        if (! $approved) {
            throw new ModelNotFoundException(__('shippingprovider::app.vendor.labels.not-found'));
        }
    }

    /**
     * Principle I: the shipment must belong to this vendor's sub-order in this
     * tenant. Same shape as Shipping's ShipmentService vendor scoping
     * (047-shipping-audit) — a lightweight existence check, not a cross-module
     * Eloquent write. 404 on miss.
     *
     * @throws ModelNotFoundException when the vendor does not own the shipment.
     */
    protected function ensureVendorOwnsShipment(int $tenantId, int $vendorId, int $shipmentId): void
    {
        $owns = DB::table('shipments')
            ->where('id', $shipmentId)
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->exists();

        if (! $owns) {
            throw new ModelNotFoundException(__('shippingprovider::app.vendor.labels.not-found'));
        }
    }

    /**
     * REQ-048-001 policy gate: the Tenant Admin must have explicitly enabled
     * vendor label-purchase for this provider. `vendor_label_purchase_enabled`
     * is a tinyint flag (0/1). A disabled flag is a deliberate policy decision,
     * not a not-found case — throws a dedicated exception mapped to 403.
     *
     * @throws VendorLabelPurchaseDisabledException when the flag is off for the provider.
     */
    protected function ensureVendorLabelPurchaseEnabled(int $tenantId, int $providerId): void
    {
        $enabled = TenantShippingProvider::query()
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->where('vendor_label_purchase_enabled', 1)
            ->exists();

        if (! $enabled) {
            throw new VendorLabelPurchaseDisabledException(
                __('shippingprovider::app.vendor.labels.purchase-disabled')
            );
        }
    }
}
