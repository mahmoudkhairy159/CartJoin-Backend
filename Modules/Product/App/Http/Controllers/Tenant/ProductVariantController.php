<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Contracts\ProductVariantServiceInterface;
use Modules\Product\App\Http\Requests\Tenant\Product\GenerateVariantsRequest;
use Modules\Product\App\Http\Requests\Tenant\Product\UpdateVariantRequest;
use Modules\Product\App\Models\Product;
use Modules\Product\App\resources\Tenant\Product\ProductVariantCollection;
use Modules\Product\App\resources\Tenant\Product\ProductVariantResource;

class ProductVariantController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ProductVariantServiceInterface $variantService,
        protected ProductServiceInterface $productService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:catalog.products.show'])->only(['index']);
        $this->middleware(['tenantPermission:catalog.products.update'])->only(['generate', 'update', 'destroy']);
    }

    protected function getService(): ProductVariantServiceInterface
    {
        return $this->variantService;
    }

    protected function resourceClass(): string
    {
        return ProductVariantResource::class;
    }

    protected function collectionClass(): string
    {
        return ProductVariantCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'sku',
            'price',
            'weight',
            'is_active',
            'sort_order',
        ];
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
     * Ensure the product belongs to the authenticated tenant.
     */
    protected function loadOwnedProduct(int $productId): Product
    {
        $product = Product::where('id', $productId)
            ->where('tenant_id', $this->resolvedTenantId())
            ->firstOrFail();

        return $product;
    }

    public function index(Request $request, int $productId): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $variants = $this->variantService->getForProduct(
                $productId,
                ApiPagination::limit($request->query('per_page')),
            );

            return $this->successResponse(new ProductVariantCollection($variants));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function generate(int $productId, GenerateVariantsRequest $request): JsonResponse
    {
        try {
            $product = $this->loadOwnedProduct($productId);
            $variants = $this->variantService->generate($product, $request->input('matrix', []));

            return $this->successResponse(
                ProductVariantResource::collection($variants),
                __('product::app.products.variants-generated'),
                201
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function update(int $productId, int $variantId, UpdateVariantRequest $request): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $variant = $this->variantService->updateVariant($productId, $variantId, $request->validated());

            return $this->successResponse(new ProductVariantResource($variant));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $productId, int $variantId): JsonResponse
    {
        try {
            $this->loadOwnedProduct($productId);
            $this->variantService->deleteVariant($productId, $variantId);

            return $this->messageResponse(__('product::app.products.variant-deleted'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
