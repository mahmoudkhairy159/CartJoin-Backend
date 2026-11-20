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
use Modules\Shipping\App\Contracts\ShippingRateServiceInterface;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingRate\StoreShippingRateRequest;
use Modules\Shipping\App\Http\Requests\Tenant\ShippingRate\UpdateShippingRateRequest;
use Modules\Shipping\App\resources\Tenant\ShippingRate\ShippingRateCollection;
use Modules\Shipping\App\resources\Tenant\ShippingRate\ShippingRateResource;

class ShippingRateController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ShippingRateServiceInterface $rateService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-rates.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:shipping-rates.create')->only(['store']);
        $this->middleware('tenantPermission:shipping-rates.update')->only(['update']);
        $this->middleware('tenantPermission:shipping-rates.destroy')->only(['destroy']);
    }

    protected function getService(): ShippingRateServiceInterface
    {
        return $this->rateService;
    }

    protected function resourceClass(): string
    {
        return ShippingRateResource::class;
    }

    protected function collectionClass(): string
    {
        return ShippingRateCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'rate',
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $data = $this->rateService->listForTenant(
            (int) $this->resolvedTenantId(),
            $request->only(['search', 'shippingMethodId', 'isFree', 'amountRange', 'dateRange']),
            ApiPagination::limit($request->query('per_page')),
            $this->indexSortBy($request),
            $this->indexSortDirection($request),
        );

        return $this->successResponse(new ShippingRateCollection($data));
    }

    public function listForMethod(int $method): JsonResponse
    {
        try {
            $data = $this->rateService->listForMethod((int) $this->resolvedTenantId(), $method);

            return $this->successResponse(ShippingRateResource::collection($data));
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function show(int $rate): JsonResponse
    {
        try {
            $data = $this->rateService->findOneForTenant((int) $this->resolvedTenantId(), $rate);

            return $this->successResponse(new ShippingRateResource($data));
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreShippingRateRequest $request, int $method): JsonResponse
    {
        try {
            $this->rateService->createForMethod((int) $this->resolvedTenantId(), $method, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.rates.created-successfully'), true, 201);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateShippingRateRequest $request, int $rate): JsonResponse
    {
        try {
            $this->rateService->updateForTenant((int) $this->resolvedTenantId(), $rate, $request->validated());

            return $this->messageResponse(__('shipping::app.tenant.rates.updated-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $rate): JsonResponse
    {
        try {
            $this->rateService->deleteForTenant((int) $this->resolvedTenantId(), $rate);

            return $this->messageResponse(__('shipping::app.tenant.rates.deleted-successfully'), true, 200);
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    protected function notFoundMessage(): string
    {
        return __('shipping::app.errors.not-found');
    }
}
