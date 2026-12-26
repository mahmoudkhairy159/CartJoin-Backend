<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Tenant;

use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Shipping\App\Contracts\ShippingZoneServiceInterface;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingZone\ListShippingZonesRequest;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingZone\StoreShippingZoneRequest;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingZone\UpdateShippingZoneRequest;
use Modules\Shipping\App\resources\Tenant\ShippingZone\ShippingZoneCollection;
use Modules\Shipping\App\resources\Tenant\ShippingZone\ShippingZoneResource;

class ShippingZoneController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ShippingZoneServiceInterface $zoneService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-zones.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:shipping-zones.create')->only(['store']);
        $this->middleware('tenantPermission:shipping-zones.update')->only(['update']);
        $this->middleware('tenantPermission:shipping-zones.destroy')->only(['destroy']);
    }

    protected function getService(): ShippingZoneServiceInterface
    {
        return $this->zoneService;
    }

    protected function resourceClass(): string
    {
        return ShippingZoneResource::class;
    }

    protected function collectionClass(): string
    {
        return ShippingZoneCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'is_active',
            'sort_order',
        ];
    }

    public function index(ListShippingZonesRequest $request): JsonResponse
    {
        $data = $this->zoneService->listForTenant(
            (int) $this->resolvedTenantId(),
            $request->filters(),
        );

        return $this->successResponse(new ShippingZoneCollection($data));
    }

    public function show(int $zone): JsonResponse
    {
        try {
            $data = $this->zoneService->findOneForTenant((int) $this->resolvedTenantId(), $zone);

            return $this->successResponse(new ShippingZoneResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreShippingZoneRequest $request): JsonResponse
    {
        $this->zoneService->createForTenant((int) $this->resolvedTenantId(), $request->validated());

        return $this->messageResponse(__('shipping::app.tenant.zones.created-successfully'), true, 201);
    }

    public function update(UpdateShippingZoneRequest $request, int $zone): JsonResponse
    {
        try {
            $this->zoneService->updateForTenant((int) $this->resolvedTenantId(), $zone, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.zones.updated-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $zone): JsonResponse
    {
        try {
            $this->zoneService->deleteForTenant((int) $this->resolvedTenantId(), $zone);

            return $this->messageResponse(__('shipping::app.tenant.zones.deleted-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    protected function notFoundMessage(): string
    {
        return __('shipping::app.errors.not-found');
    }
}
