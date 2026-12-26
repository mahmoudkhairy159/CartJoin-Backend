<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\resources\User\Product\ProductCollection;
use Modules\Product\App\resources\User\Product\ProductResource;
use Modules\Product\App\Support\StorefrontProductProjection;

/**
 * Storefront-facing product controller. Customers and guests browse only
 * publishable products (ACTIVE + published + has active priced variant).
 *
 * Tenant scoping comes only from canonical TenantContext. The canonical
 * resolver validates the storefront address before this controller runs;
 * unresolvable context returns the uniform anti-enumeration 404.
 */
class ProductController extends BaseController
{
    protected string $guard = 'user-api';

    public function __construct(
        protected ProductServiceInterface $productService,
    ) {
        // Guests and authenticated customers browse the same resolved store.
        Auth::setDefaultDriver($this->guard);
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
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('product::app.products.not-found'),
                    404
                );
            }

            $filters = array_merge(
                $request->only([
                    'search', 'categoryId', 'brandId', 'vendorId',
                    'minPrice', 'maxPrice', 'inStock', 'sort',
                ]),
                [
                    'tenantId' => $tenantId,
                    // Force the storefront publishability filter (REQ-017).
                    'published' => true,
                ],
            );

            $data = $this->productService->getAll(
                filters: $filters,
                with: StorefrontProductProjection::CARD_RELATIONS,
                selected: StorefrontProductProjection::CARD_COLUMNS,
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
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('product::app.products.not-found'),
                    404
                );
            }

            $product = $this->productService->publishedBySlug($tenantId, $slug);

            return $this->successResponse(new ProductResource($product));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
