<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Http\Requests\Tenant\ProductPrice\StoreProductPriceRequest;
use Modules\Pricing\App\Http\Requests\Tenant\ProductPrice\UpdateProductPriceRequest;
use Modules\Pricing\App\resources\Tenant\ProductPrice\ProductPriceCollection;
use Modules\Pricing\App\resources\Tenant\ProductPrice\ProductPriceResource;

class ProductPriceController extends BaseController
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

    /**
     * Tenant surface: list every price row of this tenant's catalog —
     * tenant-owned AND vendor-set — scoped by tenant_id in the service layer.
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'variantId', 'type', 'minQty', 'active', 'priceRange', 'dateRange']),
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreProductPriceRequest $request): JsonResponse
    {
        $this->requireTenantVariant((int) $request->validated('variant_id'));

        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        $this->requireTenantOwnership($id);

        return $this->handleShow($id);
    }

    public function update(UpdateProductPriceRequest $request, int $id): JsonResponse
    {
        $this->requireTenantOwnership($id);
        $variantId = $request->validated('variant_id');
        if ($variantId !== null) {
            $this->requireTenantVariant((int) $variantId);
        }

        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->requireTenantOwnership($id);

        return $this->handleDestroy($id);
    }

    private function requireTenantVariant(int $id): void
    {
        if (! $this->productPriceService->hasTenantVariant($id)) {
            $message = __('pricing::app.product-price.variant-not-found');

            throw new HttpResponseException($this->errorResponse(['variant_id' => [$message]], $message, 404));
        }
    }

    /**
     * Verify the row belongs to this tenant (and is tenant-owned).
     * Throws a "not found" message so the base handler maps it to 404,
     * never 403 — cross-tenant existence cannot be enumerated.
     */
    protected function requireTenantOwnership(int $id): void
    {
        $row = $this->productPriceService
            ->scopeForCurrentGuard()
            ->where('id', $id)
            ->first();

        if (! $row) {
            abort(404, __('pricing::app.product-price.not-found'));
        }
    }
}
