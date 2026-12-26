<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantPageRequest;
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
        // Resolve the parent after permission checks and before FormRequest validation.
        $this->middleware(function (Request $request, Closure $next): mixed {
            try {
                $product = $this->productService->requireTenantProduct(
                    $this->resolvedTenantId(),
                    (int) $request->route('productId'),
                );
            } catch (\Exception $e) {
                return $this->handleNotFoundException($e);
            }

            $request->attributes->set(Product::class, $product);

            return $next($request);
        });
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

    public function index(TenantPageRequest $request, int $productId): JsonResponse
    {
        try {
            $variants = $this->variantService->getForProduct(
                $productId,
                $request->pageSize(),
                (int) $request->validated('page', 1),
            );

            return $this->successResponse(new ProductVariantCollection($variants));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function generate(int $productId, GenerateVariantsRequest $request): JsonResponse
    {
        try {
            $variants = $this->variantService->generate($request->attributes->get(Product::class), $request->validated('matrix'));

            return $this->successResponse(
                ProductVariantResource::collection($variants),
                __('product::app.products.variants-generated'),
                201
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(int $productId, int $variantId, UpdateVariantRequest $request): JsonResponse
    {
        try {
            $variant = $this->variantService->updateVariant($productId, $variantId, $request->validated());

            return $this->successResponse(new ProductVariantResource($variant));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $productId, int $variantId): JsonResponse
    {
        try {
            $this->variantService->deleteVariant($productId, $variantId);

            return $this->messageResponse(__('product::app.products.variant-deleted'), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
