<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\ApiPagination;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Product\App\Contracts\ProductImportServiceInterface;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Http\Requests\Tenant\Product\ExportProductsRequest;
use Modules\Product\App\Http\Requests\Tenant\Product\ImportProductsRequest;
use Modules\Product\App\Http\Requests\Tenant\Product\ListProductDropdownRequest;
use Modules\Product\App\Http\Requests\Tenant\Product\StoreProductRequest;
use Modules\Product\App\Http\Requests\Tenant\Product\UpdateProductRequest;
use Modules\Product\App\resources\Tenant\Product\ProductCollection;
use Modules\Product\App\resources\Tenant\Product\ProductPreviewResource;
use Modules\Product\App\resources\Tenant\Product\ProductResource;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ProductServiceInterface $productService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.products.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['tenantPermission:catalog.products.create'])->only(['store']);
        $this->middleware(['tenantPermission:catalog.products.update'])->only(['update']);
        $this->middleware(['tenantPermission:catalog.products.destroy'])->only(['destroy']);
        $this->middleware(['tenantPermission:catalog.products.export'])->only(['export']);
        $this->middleware(['tenantPermission:catalog.products.import'])->only(['import', 'importResult']);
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
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'type',
            'status',
            'sku',
            'sort_order',
            'weight',
            'published_at',
        ];
    }

    public const MULTI_ID_FILTERS = ['brandId', 'categoryId', 'vendorId'];

    public const INDEX_FILTERS = ['search', 'status', 'type', 'vendorId', 'brandId', 'categoryId', 'isFeatured', 'dateRange'];

    protected function indexFilters(Request $request): array
    {
        // Force tenant scoping from the authenticated user — never the request body.
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations', 'brand.translations', 'categories.translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'tenant_id', 'vendor_id', 'brand_id', 'type', 'status', 'sku', 'slug', 'image', 'image_variants', 'sort_order', 'is_featured', 'published_at', 'created_at'];
    }

    protected function showWith(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'translations',
            'brand.translations',
            'vendor.translations',
            'vendor.tenantVendors' => fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->select('id', 'vendor_id'),
            'categories.translations',
            'images',
            'variants.translations',
        ];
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
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Cross-tenant access returns 404 (not 403) per the constitution.
     */
    protected function requireTenantOwnership(int $id): void
    {
        $product = $this->productService->findOneById($id);

        if ((int) $product->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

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
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function listDropdown(ListProductDropdownRequest $request): JsonResponse
    {
        try {
            $productIds = $request->validated('productIds');
            if ($productIds !== null) {
                $products = $this->productService->getAll(
                    filters: ['tenantId' => $this->resolvedTenantId(), 'productIds' => $productIds],
                    with: ['translations:id,product_id,locale,name,slug'],
                    selected: ['id', 'slug', 'image'],
                    perPage: count($productIds),
                );

                return $this->successResponse(ProductPreviewResource::collection($products->getCollection()));
            }

            $filters = array_merge(
                $request->only(['search', 'status', 'type']),
                ['tenantId' => $this->resolvedTenantId()],
            );
            $products = $this->productService->getAll(
                $filters,
                with: ['translations:id,product_id,locale,name,slug'],
                selected: ['id', 'slug', 'image'],
                sortBy: 'id',
                perPage: ApiPagination::limit($request->query('per_page'), 10),
            );

            return $this->successResponse(ProductPreviewResource::collection($products));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function export(ExportProductsRequest $request): JsonResponse|BinaryFileResponse
    {
        app(FeaturePolicyServiceInterface::class)->assertAvailable($this->resolvedTenantId(), 'tenant.catalog.export');

        try {
            return $this->handleExportResult($this->productService->export($this->exportFilters($request)));
        } catch (ModelNotFoundException $error) {
            return $this->handleNotFoundException($error);
        }
    }

    protected function exportFilters(Request $request): array
    {
        if ($request->has('product_ids')) {
            return ['tenantId' => $this->resolvedTenantId(), 'productIds' => $request->input('product_ids')];
        }

        return array_merge(
            $request->only(['search', 'status', 'type', 'vendorId', 'brandId']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    public function importResult(int $id): JsonResponse
    {
        try {
            return $this->successResponse(app(ProductImportServiceInterface::class)->result($id), __('product::app.review.import_result'));
        } catch (\Exception $error) {
            return $this->handleNotFoundException($error);
        }
    }

    public function import(ImportProductsRequest $request): JsonResponse
    {
        try {
            $result = $this->productService->import(
                $request->validated('file'),
                tenantId: $this->resolvedTenantId(),
            );

            return $this->handleImportResult($result);
        } catch (FeatureUnavailableException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }
}
