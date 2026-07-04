<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddShipmentEventRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddTrackingRequest;
use Modules\Shipping\App\Http\Requests\Vendor\Shipment\StoreVendorShipmentRequest;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;
use Modules\Shipping\App\resources\Vendor\Shipment\ShipmentCollection;
use Modules\Shipping\App\resources\Vendor\Shipment\ShipmentResource;

/**
 * Vendor-portal shipment controller. Dual-scoped: tenant_id (resolved from
 * context) + vendor_id (from auth). Wrong-scope looks like not-found → 404
 * (Principle I — never 403).
 */
class ShipmentController extends Controller
{
    use ApiResponseTrait;
    use ResolvesTenantContext;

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

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $vendorId = $this->resolvedVendorId();

        $data = $this->shipmentService->listForVendor($tenantId, $vendorId, $request->only(['search', 'status', 'orderId', 'dateRange']));

        return $this->successResponse(new ShipmentCollection($data));
    }

    public function show(int $shipment): JsonResponse
    {
        try {
            $data = $this->shipmentService->findOneForVendor(
                $this->resolvedTenantId(),
                $this->resolvedVendorId(),
                $shipment,
            );

            return $this->successResponse(new ShipmentResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }

    public function store(StoreVendorShipmentRequest $request): JsonResponse
    {
        try {
            $shipment = $this->shipmentService->createForVendor(
                $this->resolvedTenantId(),
                $this->resolvedVendorId(),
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
        try {
            $this->shipmentService->addTrackingForVendor(
                $this->resolvedTenantId(),
                $this->resolvedVendorId(),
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
        try {
            $event = $this->shipmentService->addEventForVendor(
                $this->resolvedTenantId(),
                $this->resolvedVendorId(),
                $shipment,
                $request->validated(),
            );

            return $this->successResponse(new ShipmentEventResource($event), __('shipping::app.vendor.shipments.event-added'), 201);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('shipping::app.errors.not-found'), 404);
        }
    }
}
