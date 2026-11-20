<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Http\Requests\Admin\Product\StoreProductRequest;
use Modules\Product\App\Http\Requests\Admin\Product\UpdateProductRequest;
use Modules\Product\App\resources\Admin\Product\ProductCollection;
use Modules\Product\App\resources\Admin\Product\ProductResource;

class ProductController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ProductServiceInterface $productService,
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:catalog.products.show'])->only(['index', 'show']);
        $this->middleware(['permission:catalog.products.create'])->only(['store']);
        $this->middleware(['permission:catalog.products.update'])->only(['update']);
        $this->middleware(['permission:catalog.products.destroy'])->only(['destroy']);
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

    protected function indexFilters(Request $request): array
    {
        // Admin sees across tenants — tenantId is a filter, not a fixed scope.
        return $request->only(['search', 'status', 'type', 'tenantId', 'vendorId', 'brandId', 'categoryId', 'isFeatured', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return ['translations', 'tenant.translations', 'vendor.translations', 'brand.translations'];
    }

    protected function showWith(): array
    {
        // Gallery + variants feed the admin detail page (read-only there);
        // authoring lives on the tenant guard.
        return ['translations', 'tenant.translations', 'vendor.translations', 'brand.translations', 'categories.translations', 'images', 'variants.translations', 'variants.image'];
    }

    protected function notFoundMessage(): string
    {
        return __('product::app.products.not-found');
    }

    protected function deletedMessage(): string
    {
        return __('product::app.products.deleted-successfully');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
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
