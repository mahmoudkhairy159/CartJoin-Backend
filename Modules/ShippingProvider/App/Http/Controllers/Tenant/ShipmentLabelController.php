<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ShipmentLabel\StoreShipmentLabelRequest;
use Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel\ShipmentLabelCollection;
use Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel\ShipmentLabelResource;

class ShipmentLabelController extends BaseController
{
    protected ?int $tenantID;

    public function __construct(
        protected ShipmentLabelServiceInterface $labelService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->tenantID = Auth::guard('tenant-api')->user()?->tenant_id;

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-labels.show')->only(['index']);
        $this->middleware('tenantPermission:shipping-labels.create')->only(['store']);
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
        $labels = $this->labelService->listForShipment((int) $this->tenantID, $shipmentId);

        return $this->successResponse(new ShipmentLabelCollection($labels));
    }

    public function store(StoreShipmentLabelRequest $request, int $shipmentId): JsonResponse
    {
        try {
            $label = $this->labelService->createForShipment(
                (int) $this->tenantID,
                $shipmentId,
                $request->validated(),
            );

            return $this->successResponse(
                new ShipmentLabelResource($label->load('provider')),
                __('shippingprovider::app.tenant.labels.created-successfully'),
                201,
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function destroy(int $shipmentId, int $id): JsonResponse
    {
        try {
            // findOneForTenant already enforced tenant scope; delete the
            // resolved instance directly to avoid a second unscoped lookup.
            $label = $this->labelService->findOneForTenant((int) $this->tenantID, $id);
            $label->delete();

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
