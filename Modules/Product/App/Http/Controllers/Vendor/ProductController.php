<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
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
        $this->middleware(['vendorPermission:vendor.products.update'])->only(['update']);
        $this->middleware(['vendorPermission:vendor.products.submit'])->only(['submitForReview']);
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
     * Lazily resolve the tenant_id from the middleware-merged request value.
     *
     * The shared ResolveVendorTenantMiddleware (from Modules/Vendor) reads
     * X-Tenant-ID, validates an approved tenant_vendors row, and merges
     * the resolved tenant_id into the request via $request->merge().
     * We read it here, never in the constructor — Laravel instantiates
     * controllers once for middleware gathering before the pipeline runs,
     * so a constructor-captured value would always be null. (See the
     * 030-vendor-audit post-merge review for the identical bug.)
     *
     * Returns null when the middleware has not set a tenant (should have
     * already 404'd, but defense in depth).
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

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
            $request->only(['search', 'status', 'type', 'brandId', 'categoryId']),
            [
                'tenantId' => $tenantId,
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
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            abort(404);
        }

        Product::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $this->resolvedVendorId())
            ->firstOrFail();
    }

    public function index(Request $request): JsonResponse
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
            $this->requireVendorOwnership($id);

            return $this->handleShow($id);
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
