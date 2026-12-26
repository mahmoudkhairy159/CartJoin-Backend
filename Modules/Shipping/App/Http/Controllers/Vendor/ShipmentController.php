<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddShipmentEventRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddTrackingRequest;
use Modules\Shipping\App\Http\Requests\Vendor\Shipment\ListShipmentsRequest;
use Modules\Shipping\App\Http\Requests\Vendor\Shipment\StoreVendorShipmentRequest;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;
use Modules\Shipping\App\resources\Vendor\Shipment\ShipmentCollection;
use Modules\Shipping\App\resources\Vendor\Shipment\ShipmentResource;

/**
 * Vendor-portal shipment controller. Dual-scoped: tenant_id (resolved from
 * context) + vendor_id (from auth). Wrong-scope looks like not-found → 404
 * (Principle I — never 403).
 *
 * Tenant scope is resolved once per request by the shared
 * ResolveVendorTenantMiddleware (mounted on the route group in
 * RouteServiceProvider), which validates X-Tenant-ID against an approved
 * tenant_vendors row and merges the value into the request. We read it lazily
 * below — never in the constructor (Laravel instantiates controllers once for
 * middleware gathering before the pipeline runs, so a constructor-captured
 * value would always be null).
 */
class ShipmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected ShipmentServiceInterface $shipmentService,
    ) {
        Auth::setDefaultDriver('vendor-api');

        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:vendor.shipments.show')->only(['index', 'show']);
        $this->middleware('vendorPermission:vendor.shipments.create')->only(['store']);
        $this->middleware('vendorPermission:vendor.shipments.tracking')->only(['addTracking']);
        $this->middleware('vendorPermission:vendor.shipments.events')->only(['addEvent']);
    }

    /**
     * Lazily resolve the tenant_id from the middleware-merged request value.
     *
     * The shared ResolveVendorTenantMiddleware (from Modules/Vendor) reads
     * X-Tenant-ID, validates an approved tenant_vendors row, and merges the
     * resolved tenant_id into the request via $request->merge(). We read it
     * here, never in the constructor — Laravel instantiates controllers once
     * for middleware gathering before the pipeline runs, so a constructor-
     * captured value would always be null. (See 030-vendor-audit's post-merge
     * review for the identical bug.)
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * Lazily resolve the vendor_id from the authenticated vendor admin.
     *
     * Unlike tenant_id, VendorAdmin genuinely carries a vendor_id column, so
     * this is read straight from the guard.
     */
    protected function vendorId(): ?int
    {
        $vendorId = Auth::guard('vendor-api')->user()?->vendor_id;

        return $vendorId !== null ? (int) $vendorId : null;
    }

    public function index(ListShipmentsRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }

        $data = $this->shipmentService->listForVendor($tenantId, $vendorId, $request->filters());

        return $this->successResponse(new ShipmentCollection($data));
    }

    public function show(int $shipment): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }

        try {
            $data = $this->shipmentService->findOneForVendor(
                $tenantId,
                $vendorId,
                $shipment,
            );

            return $this->successResponse(new ShipmentResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }

    public function store(StoreVendorShipmentRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }

        try {
            $shipment = $this->shipmentService->createForVendor(
                $tenantId,
                $vendorId,
                $request->validated(),
            );

            return $this->successResponse(new ShipmentResource($shipment), __('shipping::app.vendor.shipments.created-successfully'), 201);
        } catch (ModelNotFoundException $e) {
            // Vendor owns no items in the order → 404 (Principle I).
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }

    public function addTracking(AddTrackingRequest $request, int $shipment): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }

        try {
            $this->shipmentService->addTrackingForVendor(
                $tenantId,
                $vendorId,
                $shipment,
                $request->validated(),
            );

            return $this->messageResponse(__('shipping::app.vendor.shipments.tracking-added'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }

    public function addEvent(AddShipmentEventRequest $request, int $shipment): JsonResponse
    {
        $tenantId = $this->tenantId();
        $vendorId = $this->vendorId();

        if ($tenantId === null || $vendorId === null) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }

        try {
            $event = $this->shipmentService->addEventForVendor(
                $tenantId,
                $vendorId,
                $shipment,
                $request->validated(),
            );

            return $this->successResponse(new ShipmentEventResource($event), __('shipping::app.vendor.shipments.event-added'), 201);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }
}
