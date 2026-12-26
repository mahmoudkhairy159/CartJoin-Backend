<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Http\Controllers\ScopedProductPriceController;
use Modules\Pricing\App\Http\Requests\Tenant\ProductPrice\StoreProductPriceRequest;
use Modules\Pricing\App\Http\Requests\Tenant\ProductPrice\UpdateProductPriceRequest;
use Modules\Pricing\App\resources\Tenant\ProductPrice\ProductPriceCollection;
use Modules\Pricing\App\resources\Tenant\ProductPrice\ProductPriceResource;

class ProductPriceController extends ScopedProductPriceController
{
    protected string $guard;

    public function __construct(
        protected ProductPriceServiceInterface $productPriceService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:pricing.product-prices.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:pricing.product-prices.create'])->only(['store']);
        $this->middleware(['tenantPermission:pricing.product-prices.update'])->only(['update']);
        $this->middleware(['tenantPermission:pricing.product-prices.destroy'])->only(['destroy']);
    }

    protected function getService(): ProductPriceServiceInterface
    {
        return $this->productPriceService;
    }

    protected function resourceClass(): string
    {
        return ProductPriceResource::class;
    }

    protected function collectionClass(): string
    {
        return ProductPriceCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'type',
            'price',
        ];
    }

    public const INDEX_FILTERS = ['search', 'variantId', 'type', 'minQty', 'active', 'priceRange', 'dateRange'];

    /**
     * Tenant surface: list every price row of this tenant's catalog —
     * tenant-owned AND vendor-set — scoped by tenant_id in the service layer.
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => app(TenantContextInterface::class)->id(), 'vendorId' => null],
        );
    }

    protected function indexWith(): array
    {
        return ['variant'];
    }

    protected function showWith(): array
    {
        return ['variant', 'tenant'];
    }

    protected function createdMessage(): string
    {
        return __('pricing::app.product-price.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('pricing::app.product-price.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('pricing::app.product-price.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('pricing::app.product-price.not-found');
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreProductPriceRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        $this->requirePriceOwnership($id);

        return $this->handleShow($id);
    }

    public function update(UpdateProductPriceRequest $request, int $id): JsonResponse
    {
        $this->requirePriceOwnership($id);

        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->requirePriceOwnership($id);

        return $this->handleDestroy($id);
    }
}
