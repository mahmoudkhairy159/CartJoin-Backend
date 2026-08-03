<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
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
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->labelRepository;
    }

    // ---------------------------------------------------------------------
    // Tenant-scoped
    // ---------------------------------------------------------------------

    public function listForShipment(int $tenantId, int $shipmentId): Collection
    {
        return ShipmentLabel::query()
            ->where('tenant_id', $tenantId)
            ->where('shipment_id', $shipmentId)
            ->with('provider')
            ->latest('id')
            ->get();
    }

    /**
     * Tenant label creation (existing surface). REQ-048-002: attempt the
     * tenant's enabled carrier adapter first; fall back to the request-supplied
     * manual upload (label file / tracking_number) when no adapter is available
     * or it declines. Behavior is unchanged from today when only ManualCarrier
     * is configured — the manual path runs exactly as before.
     */
    public function createForShipment(int $tenantId, int $shipmentId, array $data): ShipmentLabel
    {
        $data['tenant_id'] = $tenantId;
        $data['shipment_id'] = $shipmentId;

        $this->applyCarrierLabel($tenantId, $shipmentId, $data);

        $label = $this->labelRepository->createOne($data);

        if (! $label) {
            throw new \Exception(__('basemodule::app.create-failed'));
        }

        return $label;
    }

    /**
     * @throws \Exception when the label does not exist or is owned by another tenant.
     */
    public function findOneForTenant(int $tenantId, int $id): ShipmentLabel
    {
        $label = ShipmentLabel::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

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

        return ShipmentLabel::query()
            ->where('tenant_id', $tenantId)
            ->where('shipment_id', $shipmentId)
            ->whereHas('shipment', function ($q) use ($vendorId): void {
                $q->where('vendor_id', $vendorId);
            })
            ->with('provider')
            ->latest('id')
            ->get();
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

        $data['tenant_id'] = $tenantId;
        $data['shipment_id'] = $shipmentId;

        $this->applyCarrierLabel($tenantId, $shipmentId, $data);

        $label = $this->labelRepository->createOne($data);

        if (! $label) {
            throw new \Exception(__('basemodule::app.create-failed'));
        }

        return $label;
    }

    // ---------------------------------------------------------------------
    // Carrier-adapter wiring — REQ-048-002
    // ---------------------------------------------------------------------

    /**
     * Resolve the tenant's enabled carrier for the request's provider and, when
     * a non-manual driver is bound, ask it to purchase the label — overwriting
     * any client-supplied label_path/tracking_number with the adapter's result.
     * When only the default ManualCarrier is bound (today's only driver) the
     * payload is left untouched so the existing manual-upload path runs as-is.
     *
     * Reuses the named-binding resolution pattern already correct in
     * ShippingWebhookService::resolveCarrier() ("carrier.{code}" wins, falls
     * back to the default CarrierInterface binding).
     */
    protected function applyCarrierLabel(int $tenantId, int $shipmentId, array &$data): void
    {
        $providerId = isset($data['provider_id']) ? (int) $data['provider_id'] : null;
        if (! $providerId) {
            return;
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
                }
            } catch (\Throwable $e) {
                // Provider outage fallback (doc's own rule): never block label
                // recording on an adapter failure — degrade to manual entry.
                report($e);
            }
        }
    }

    /**
     * Resolve a *named* carrier driver for the provider ("carrier.{code}").
     * Returns null when no named binding exists — i.e. only the default
     * ManualCarrier would apply, in which case the caller skips the adapter
     * path and uses the manual upload. This is the adapter-first /
     * manual-fallback decision point for REQ-048-002.
     */
    protected function resolveCarrierForProvider(int $providerId): ?CarrierInterface
    {
        $provider = ShippingProvider::find($providerId);
        if (! $provider) {
            return null;
        }

        $namedBinding = "carrier.{$provider->code}";
        if (app()->bound($namedBinding)) {
            return app($namedBinding);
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
