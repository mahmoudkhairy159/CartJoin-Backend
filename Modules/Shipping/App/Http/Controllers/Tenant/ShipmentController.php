<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Tenant;

use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddShipmentEventRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\AddTrackingRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\DeliveryExceptionCommandRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\ListShipmentsRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\StoreShipmentRequest;
use Modules\Shipping\App\Http\Requests\Tenant\Shipment\UpdateShipmentRequest;
use Modules\Shipping\App\resources\Tenant\Shipment\ShipmentCollection;
use Modules\Shipping\App\resources\Tenant\Shipment\ShipmentResource;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;

class ShipmentController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ShipmentServiceInterface $shipmentService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipments.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:shipments.create')->only(['store']);
        $this->middleware('tenantPermission:shipments.update')->only(['update', 'deliveryException']);
        $this->middleware('tenantPermission:shipments.tracking')->only(['addTracking']);
        $this->middleware('tenantPermission:shipments.events')->only(['addEvent']);
    }

    protected function getService(): ShipmentServiceInterface
    {
        return $this->shipmentService;
    }

    protected function resourceClass(): string
    {
        return ShipmentResource::class;
    }

    protected function collectionClass(): string
    {
        return ShipmentCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'status',
        ];
    }

    public function index(ListShipmentsRequest $request): JsonResponse
    {
        $data = $this->shipmentService->listForTenant(
            (int) $this->resolvedTenantId(),
            $request->filters(),
        );

        return $this->successResponse(new ShipmentCollection($data));
    }

    public function show(int $shipment): JsonResponse
    {
        try {
            $data = $this->shipmentService->findOneForTenant((int) $this->resolvedTenantId(), $shipment);

            return $this->successResponse(new ShipmentResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreShipmentRequest $request): JsonResponse
    {
        try {
            $shipment = $this->shipmentService->createForTenant((int) $this->resolvedTenantId(), $request->validated());

            return $this->successResponse(new ShipmentResource($shipment), __('shipping::app.tenant.shipments.created-successfully'), 201);
        } catch (ModelNotFoundException $error) {
            return $this->handleNotFoundException($error);
        }
    }

    public function update(UpdateShipmentRequest $request, int $shipment): JsonResponse
    {
        try {
            $this->shipmentService->updateForTenant((int) $this->resolvedTenantId(), $shipment, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.shipments.updated-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function addTracking(AddTrackingRequest $request, int $shipment): JsonResponse
    {
        try {
            $this->shipmentService->addTracking((int) $this->resolvedTenantId(), $shipment, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.shipments.tracking-added'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function addEvent(AddShipmentEventRequest $request, int $shipment): JsonResponse
    {
        try {
            $event = $this->shipmentService->addEvent((int) $this->resolvedTenantId(), $shipment, $request->validated());

            return $this->successResponse(new ShipmentEventResource($event), __('shipping::app.tenant.shipments.event-added'), 201);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function deliveryException(DeliveryExceptionCommandRequest $request, int $shipment): JsonResponse
    {
        try {
            $updated = $this->shipmentService->deliveryExceptionCommand((int) $this->resolvedTenantId(), $shipment,
                (int) Auth::guard('tenant-api')->id(), $request->validated());

            return $this->successResponse(new ShipmentResource($updated));
        } catch (ModelNotFoundException $error) {
            return $this->handleNotFoundException($error);
        }
    }

    protected function notFoundMessage(): string
    {
        return __('shipping::app.errors.not-found');
    }
}
