<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Http\Requests\User\ListPublishedProductsRequest;
use Modules\Product\App\Http\Requests\User\ShowPublishedProductRequest;
use Modules\Product\App\resources\User\Product\ProductCollection;
use Modules\Product\App\resources\User\Product\ProductResource;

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

    public function index(ListPublishedProductsRequest $request): JsonResponse
    {
        try {
            $currency = CatalogCurrency::resolve((int) $request->validated('currency_id', 0));
            $data = $this->productService->publishedPage(
                $request->storeId(), $request->filters(), $currency, $request->perPage(),
            );
            request()->attributes->set('catalog_display_currency', $currency);

            return $this->successResponse(new ProductCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(ShowPublishedProductRequest $request, string $slug): JsonResponse
    {
        try {
            $product = $this->productService->publishedBySlug($request->storeId(), $slug);

            request()->attributes->set('catalog_display_currency', CatalogCurrency::resolve((int) $request->validated('currency_id', 0)));

            return $this->successResponse(new ProductResource($product));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
