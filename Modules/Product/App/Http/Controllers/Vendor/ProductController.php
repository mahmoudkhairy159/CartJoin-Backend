<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Vendor\VendorResourceIndexRequest;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Http\Requests\Vendor\Product\StoreProductRequest;
use Modules\Product\App\Http\Requests\Vendor\Product\UpdateProductRequest;
use Modules\Product\App\Models\Product;
use Modules\Product\App\resources\Vendor\Product\ProductCollection;
use Modules\Product\App\resources\Vendor\Product\ProductResource;

class ProductController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ProductServiceInterface $productService,
    ) {
        $this->guard = 'vendor-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor.products.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:vendor.products.create'])->only(['store']);
        $this->middleware(['vendorPermission:vendor.products.update'])->only(['update']);
        $this->middleware(['vendorPermission:vendor.products.destroy'])->only(['destroy']);
        $this->middleware(function (Request $request, Closure $next): mixed {
            try {
                $this->ownedProduct((int) $request->route('product'));
            } catch (\Exception $e) {
                return $this->handleNotFoundException($e);
            }

            return $next($request);
        })->only(['update', 'destroy']);
    }

    protected function getService(): ProductServiceInterface
    {
        return $this->productService;
    }

    protected function resourceClass(): string
    {
        return ProductResource::class;
    }

    protected function collectionClass(): string
    {
        return ProductCollection::class;
    }

    /** The approved workspace is resolved by middleware after construction. */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public const MULTI_ID_FILTERS = ['brandId', 'categoryId'];

    public const INDEX_FILTERS = ['search', 'status', 'type', 'brandId', 'categoryId'];

    /**
     * Dual-scoping: every query restricts to the authenticated vendor
     * AND the current tenant workspace (Constitution Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        return array_merge(
            parent::indexFilters($request),
            [
                'tenantId' => $tenantId,
                'vendorId' => $this->resolvedVendorId(),
            ],
        );
    }

    protected function indexWith(): array
    {
        return ['translations', 'brand.translations', 'categories.translations'];
    }

    protected function showWith(): array
    {
        return ['translations', 'brand.translations', 'categories.translations', 'images', 'variants.translations'];
    }

    protected function createdMessage(): string
    {
        return __('product::app.products.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('product::app.products.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('product::app.products.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('product::app.products.not-found');
    }

    protected function resolvedVendorId(): int
    {
        $vendorId = Auth::guard($this->guard)->user()?->vendor_id;
        abort_if($vendorId === null, 401);

        return (int) $vendorId;
    }

    /**
     * Vendor dual-ownership: vendor_id + tenant_id must both match.
     * Cross-vendor access returns 404 per the constitution.
     */
    private function ownedProduct(int $id, array $with = []): Product
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            throw (new ModelNotFoundException)->setModel(Product::class, [$id]);
        }

        return $this->productService->requireVendorProduct($tenantId, $this->resolvedVendorId(), $id, $with);
    }

    public function index(VendorResourceIndexRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return $this->errorResponse(
                [],
                __('product::app.products.not-found'),
                404
            );
        }

        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            return $this->successResponse(new ProductResource($this->ownedProduct($id, $this->showWith())));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return $this->errorResponse(
                [],
                __('product::app.products.not-found'),
                404
            );
        }

        return $this->handleStore($request);
    }

    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }
}
