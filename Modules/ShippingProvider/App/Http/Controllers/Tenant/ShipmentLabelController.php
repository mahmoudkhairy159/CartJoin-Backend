<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel\StoreShipmentLabelRequest;
use Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel\LabelProviderResource;
use Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel\ShipmentLabelCollection;
use Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel\ShipmentLabelResource;

class ShipmentLabelController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ShipmentLabelServiceInterface $labelService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-labels.show')->only(['index']);
        $this->middleware('tenantPermission:shipping-labels.create')->only(['store', 'providers']);
        $this->middleware('tenantPermission:shipping-labels.destroy')->only(['destroy']);
    }

    protected function getService(): ShipmentLabelServiceInterface
    {
        return $this->labelService;
    }

    protected function resourceClass(): string
    {
        return ShipmentLabelResource::class;
    }

    protected function collectionClass(): string
    {
        return ShipmentLabelCollection::class;
    }

    public function index(int $shipmentId): JsonResponse
    {
        $labels = $this->labelService->listForShipment((int) $this->resolvedTenantId(), $shipmentId);

        return $this->successResponse(new ShipmentLabelCollection($labels));
    }

    public function providers(int $shipmentId): JsonResponse
    {
        return $this->successResponse(LabelProviderResource::collection(
            $this->labelService->availableProvidersForShipment((int) $this->resolvedTenantId(), $shipmentId),
        ));
    }

    public function store(StoreShipmentLabelRequest $request, int $shipmentId): JsonResponse
    {
        try {
            $label = $this->labelService->createForShipment(
                (int) $this->resolvedTenantId(),
                $shipmentId,
                $request->validated(),
            );

            return $this->successResponse(
                new ShipmentLabelResource($label->load('provider')),
                __('shippingprovider::app.tenant.labels.created-successfully'),
                201,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $shipmentId, int $id): JsonResponse
    {
        try {
            $this->labelService->deleteForShipment((int) $this->resolvedTenantId(), $shipmentId, $id);

            return $this->messageResponse(
                __('shippingprovider::app.tenant.labels.deleted-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
