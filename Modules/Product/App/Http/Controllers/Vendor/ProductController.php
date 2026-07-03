<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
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
        $this->middleware(['vendorPermission:vendor.products.update'])->only(['update', 'submitForReview']);
        $this->middleware(['vendorPermission:vendor.products.destroy'])->only(['destroy']);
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

    /**
     * Dual-scoping: every query restricts to the authenticated vendor
     * AND the current tenant workspace (Constitution Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'status', 'type', 'brandId', 'categoryId']),
            [
                'tenantId' => $this->resolvedTenantId(),
                'vendorId' => $this->resolvedVendorId(),
            ],
        );
    }

    protected function indexWith(): array
    {
        return ['translations', 'brand', 'categories'];
    }

    protected function showWith(): array
    {
        return ['translations', 'brand', 'categories', 'images', 'variants'];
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

    protected function resolvedTenantId(): int
    {
        $tenantId = Auth::guard($this->guard)->user()?->tenant_id;
        abort_if($tenantId === null, 401);

        return (int) $tenantId;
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
    protected function requireVendorOwnership(int $id): void
    {
        $product = Product::where('id', $id)
            ->where('tenant_id', $this->resolvedTenantId())
            ->where('vendor_id', $this->resolvedVendorId())
            ->firstOrFail();
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateProductRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function submitForReview(int $id): JsonResponse
    {
        try {
            $this->requireVendorOwnership($id);
            $this->productService->submitForReview($id);

            return $this->messageResponse(__('product::app.products.submitted-for-review'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
