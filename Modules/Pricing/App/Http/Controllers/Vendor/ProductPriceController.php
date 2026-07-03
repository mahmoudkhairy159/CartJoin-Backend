<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Http\Requests\Vendor\ProductPrice\StoreProductPriceRequest;
use Modules\Pricing\App\Http\Requests\Vendor\ProductPrice\UpdateProductPriceRequest;
use Modules\Pricing\App\resources\Vendor\ProductPrice\ProductPriceCollection;
use Modules\Pricing\App\resources\Vendor\ProductPrice\ProductPriceResource;

class ProductPriceController extends BaseController
{
    protected string $guard;

    protected ?int $tenantID;

    protected ?int $vendorID;

    public function __construct(
        protected ProductPriceServiceInterface $productPriceService,
    ) {
        $this->guard = 'vendor-api';
        Auth::setDefaultDriver($this->guard);

        $this->tenantID = Auth::guard('vendor-api')->user()?->tenant_id;
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:pricing.product-prices.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:pricing.product-prices.create'])->only(['store']);
        $this->middleware(['vendorPermission:pricing.product-prices.update'])->only(['update']);
        $this->middleware(['vendorPermission:pricing.product-prices.destroy'])->only(['destroy']);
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
     * Vendor surface: dual-scoped to vendor_id AND tenant_id
     * (constitution Principle IV).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['variantId', 'type', 'minQty', 'active', 'priceRange', 'dateRange']),
            ['tenantId' => $this->tenantID, 'vendorId' => $this->vendorID],
        );
    }

    protected function indexWith(): array
    {
        return ['variant'];
    }

    protected function showWith(): array
    {
        return ['variant'];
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
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        $this->requireVendorOwnership($id);

        return $this->handleShow($id);
    }

    public function update(UpdateProductPriceRequest $request, int $id): JsonResponse
    {
        $this->requireVendorOwnership($id);

        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->requireVendorOwnership($id);

        return $this->handleDestroy($id);
    }

    /**
     * Verify the row belongs to this vendor AND current tenant workspace.
     * Wrong-tenant or wrong-vendor → 404 (never 403).
     */
    protected function requireVendorOwnership(int $id): void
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
