<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Exceptions\VendorLabelPurchaseDisabledException;
use Modules\ShippingProvider\App\Http\Requests\Vendor\ShipmentLabel\StoreVendorShipmentLabelRequest;
use Modules\ShippingProvider\App\resources\Vendor\ShipmentLabel\LabelProviderResource;
use Modules\ShippingProvider\App\resources\Vendor\ShipmentLabel\ShipmentLabelCollection;
use Modules\ShippingProvider\App\resources\Vendor\ShipmentLabel\ShipmentLabelResource;

/**
 * Vendor-portal shipment-label controller (REQ-048-001). Dual-scoped:
 * tenant_id (resolved from the X-Tenant-ID header by the shared
 * ResolveVendorTenantMiddleware, mounted on the route group) + vendor_id (from
 * auth). The shipment must belong to the vendor's sub-order in the active
 * tenant; the tenant↔vendor link must be approved; and the Tenant Admin must
 * have explicitly enabled vendor label-purchase for the provider.
 *
 * Wrong-scope / unapproved access → 404 (anti-enumeration). Policy-disabled →
 * 403 (a deliberate Tenant-Admin decision, distinct from a missing resource).
 */
class ShipmentLabelController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected ShipmentLabelServiceInterface $labelService,
    ) {
        Auth::setDefaultDriver('vendor-api');

        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:vendor.shipping-labels.show')->only(['index']);
        $this->middleware('vendorPermission:vendor.shipping-labels.create')->only(['store', 'providers']);
    }

    /**
     * Lazily resolve the tenant_id from the middleware-merged request value.
     * Never read in the constructor — Laravel instantiates controllers once for
     * middleware gathering before the pipeline runs (030-vendor-audit bug).
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    protected function vendorId(): ?int
    {
        $vendorId = Auth::guard('vendor-api')->user()?->vendor_id;

        return $vendorId !== null ? (int) $vendorId : null;
    }

    public function index(Request $request, int $shipmentId): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shippingprovider::app.vendor.labels.not-found'), 404);
        }

        try {
            $labels = $this->labelService->listForVendor($tenantId, $vendorId, $shipmentId);

            // listForVendor() returns a plain Collection — the labels of one
            // shipment are never paginated. Wrapping it in the paginated
            // ShipmentLabelCollection called total() on a Collection and
            // fataled, so this endpoint always answered 500.
            return $this->successResponse(ShipmentLabelResource::collection($labels));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shippingprovider::app.vendor.labels.not-found'), 404);
        }
    }

    public function providers(int $shipmentId): JsonResponse
    {
        abort_if($this->tenantId() === null || $this->vendorId() === null, 404);

        return $this->successResponse(LabelProviderResource::collection(
            $this->labelService->availableProvidersForShipment($this->tenantId(), $shipmentId, $this->vendorId()),
        ));
    }

    public function store(StoreVendorShipmentLabelRequest $request, int $shipmentId): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shippingprovider::app.vendor.labels.not-found'), 404);
        }

        try {
            $label = $this->labelService->createForVendor(
                $tenantId,
                $vendorId,
                $shipmentId,
                $request->validated(),
            );

            return $this->successResponse(
                new ShipmentLabelResource($label->load('provider')),
                __('shippingprovider::app.vendor.labels.created-successfully'),
                201,
            );
        } catch (VendorLabelPurchaseDisabledException $e) {
            // Policy gate (REQ-048-001): the Tenant Admin has not enabled vendor
            // label-purchase for this provider. 403, not 404 — a deliberate
            // decision the vendor is allowed to know about.
            return $this->errorResponse([], $e->getMessage(), 403);
        } catch (ModelNotFoundException $e) {
            // Wrong-scope / unapproved → 404 (anti-enumeration).
            return $this->errorResponse([], __('shippingprovider::app.vendor.labels.not-found'), 404);
        }
    }
}
