<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Controllers\Tenant;

use App\Support\ApiPagination;
use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Shipping\App\Contracts\ShippingMethodServiceInterface;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingMethod\StoreShippingMethodRequest;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingMethod\UpdateShippingMethodRequest;
use Modules\Shipping\App\resources\Tenant\ShippingMethod\ShippingMethodCollection;
use Modules\Shipping\App\resources\Tenant\ShippingMethod\ShippingMethodResource;

class ShippingMethodController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ShippingMethodServiceInterface $methodService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-methods.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:shipping-methods.create')->only(['store']);
        $this->middleware('tenantPermission:shipping-methods.update')->only(['update']);
        $this->middleware('tenantPermission:shipping-methods.destroy')->only(['destroy']);
    }

    protected function getService(): ShippingMethodServiceInterface
    {
        return $this->methodService;
    }

    protected function resourceClass(): string
    {
        return ShippingMethodResource::class;
    }

    protected function collectionClass(): string
    {
        return ShippingMethodCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'type',
            'is_active',
            'sort_order',
        ];
    }

    /**
     * List all methods for the tenant (optionally filtered by zone).
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->methodService->listForTenant(
            (int) $this->resolvedTenantId(),
            $request->only(['search', 'type', 'shippingZoneId', 'isActive', 'dateRange']),
            ApiPagination::limit($request->query('per_page')),
            $this->indexSortBy($request),
            $this->indexSortDirection($request),
        );

        return $this->successResponse(new ShippingMethodCollection($data));
    }

    /**
     * Methods under a specific zone owned by the tenant.
     */
    public function listForZone(int $zone): JsonResponse
    {
        try {
            $data = $this->methodService->listForZone((int) $this->resolvedTenantId(), $zone);

            return $this->successResponse(ShippingMethodResource::collection($data));
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function show(int $method): JsonResponse
    {
        try {
            $data = $this->methodService->findOneForTenant((int) $this->resolvedTenantId(), $method);

            return $this->successResponse(new ShippingMethodResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreShippingMethodRequest $request, int $zone): JsonResponse
    {
        try {
            $this->methodService->createForZone((int) $this->resolvedTenantId(), $zone, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.methods.created-successfully'), true, 201);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateShippingMethodRequest $request, int $method): JsonResponse
    {
        try {
            $this->methodService->updateForTenant((int) $this->resolvedTenantId(), $method, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.methods.updated-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $method): JsonResponse
    {
        try {
            $this->methodService->deleteForTenant((int) $this->resolvedTenantId(), $method);

            return $this->messageResponse(__('shipping::app.tenant.methods.deleted-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    protected function notFoundMessage(): string
    {
        return __('shipping::app.errors.not-found');
    }
}
