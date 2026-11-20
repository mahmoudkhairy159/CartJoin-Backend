<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Tenant;

use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\ShippingProvider\App\Contracts\ProviderRateQuoteServiceInterface;
use Modules\ShippingProvider\App\Http\Requests\Tenant\ProviderRateQuote\StoreProviderRateQuoteRequest;
use Modules\ShippingProvider\App\resources\Tenant\ProviderRateQuote\ProviderRateQuoteCollection;
use Modules\ShippingProvider\App\resources\Tenant\ProviderRateQuote\ProviderRateQuoteResource;

class ProviderRateQuoteController extends BaseController
{
    use ResolvesTenantContext;

    public function __construct(
        protected ProviderRateQuoteServiceInterface $rateQuoteService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:shipping-rate-quotes.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:shipping-rate-quotes.create')->only(['store']);
        $this->middleware('tenantPermission:shipping-rate-quotes.destroy')->only(['destroy']);
    }

    protected function getService(): ProviderRateQuoteServiceInterface
    {
        return $this->rateQuoteService;
    }

    protected function resourceClass(): string
    {
        return ProviderRateQuoteResource::class;
    }

    protected function collectionClass(): string
    {
        return ProviderRateQuoteCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'amount',
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $data = $this->rateQuoteService->listForTenant(
            (int) $this->resolvedTenantId(),
            $request->only(['search', 'providerId', 'isActive', 'dateRange']),
        );

        return $this->successResponse(new ProviderRateQuoteCollection($data));
    }

    public function store(StoreProviderRateQuoteRequest $request): JsonResponse
    {
        try {
            $quote = $this->rateQuoteService->createForTenant(
                (int) $this->resolvedTenantId(),
                $request->validated(),
            );

            return $this->successResponse(
                new ProviderRateQuoteResource($quote->load(['provider', 'currency'])),
                __('shippingprovider::app.tenant.rate_quotes.created-successfully'),
                201,
            );
        } catch (ModelNotFoundException $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $quote = $this->rateQuoteService->findOneForTenant((int) $this->resolvedTenantId(), $id);

            return $this->successResponse(new ProviderRateQuoteResource($quote->load(['provider', 'currency'])));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function shipmentCosts(int $shipment): JsonResponse
    {
        $includeStatementAmounts = (bool) Auth::guard('tenant-api')->user()?->hasPermission('shipping-providers.reconcile-cod');

        return $this->successResponse($this->rateQuoteService->shipmentCosts(
            (int) $this->resolvedTenantId(), $shipment, $includeStatementAmounts,
        ));
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            // findOneForTenant already enforced tenant scope; delete the
            // resolved instance directly to avoid a second unscoped lookup.
            $quote = $this->rateQuoteService->findOneForTenant((int) $this->resolvedTenantId(), $id);
            $quote->delete();

            return $this->messageResponse(
                __('shippingprovider::app.tenant.rate_quotes.deleted-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
