<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Models\Product;
use Modules\Product\App\resources\User\Product\ProductCollection;
use Modules\Product\App\resources\User\Product\ProductResource;

/**
 * Storefront-facing product controller. Customers and guests browse only
 * publishable products (ACTIVE + published + has active priced variant).
 * Tenant scoping comes from the resolved tenant context.
 */
class ProductController extends BaseController
{
    protected string $guard = 'user-api';

    public function __construct(
        protected ProductServiceInterface $productService,
    ) {
        // auth:user-api is required because resolvedTenantId() derives the
        // tenant scope from the authenticated user's tenant_id field. This
        // matches the Category, Brand, and all other User-facing storefront
        // controllers in this codebase. Guest (unauthenticated) browsing is
        // not yet supported; when it is, a request-level tenant resolver
        // (e.g. subdomain middleware) will need to replace this mechanism.
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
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

    public function index(Request $request): JsonResponse
    {
        try {
            $filters = array_merge(
                $request->only([
                    'search', 'categoryId', 'brandId', 'vendorId',
                    'minPrice', 'maxPrice', 'inStock', 'sort',
                ]),
                [
                    'tenantId' => $this->resolvedTenantId(),
                    // Force the storefront publishability filter (REQ-017).
                    'published' => true,
                ],
            );

            $data = $this->productService->getAll(
                filters: $filters,
                with: ['translations', 'brand', 'categories', 'images', 'variants'],
                perPage: (int) $request->get('per_page', 12),
            );

            return $this->successResponse(new ProductCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(string $slug): JsonResponse
    {
        try {
            $product = Product::with(['translations', 'brand', 'categories', 'images', 'variants.attributeValues.attribute'])
                ->where('slug', $slug)
                ->where('tenant_id', $this->resolvedTenantId())
                ->published()
                ->firstOrFail();

            return $this->successResponse(new ProductResource($product));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    protected function resolvedTenantId(): int
    {
        foreach (['user-api', 'tenant-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $tenantId = Auth::guard($guard)->user()->tenant_id;
                abort_if($tenantId === null, 401);

                return (int) $tenantId;
            }
        }

        abort(401);
    }
}
