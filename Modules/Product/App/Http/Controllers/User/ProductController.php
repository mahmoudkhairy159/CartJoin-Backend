<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Controllers\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Models\Product;
use Modules\Product\App\resources\User\Product\ProductCollection;
use Modules\Product\App\resources\User\Product\ProductResource;

/**
 * Storefront-facing product controller. Customers and guests browse only
 * publishable products (ACTIVE + published + has active priced variant).
 *
 * Tenant scoping is resolved from an authenticated user's tenant_id when
 * present; otherwise from a validated public X-Tenant-ID header. This
 * deviates from the spec's "domain/subdomain" clarification because no
 * such mechanism exists in the codebase (no tenants.domain column, no
 * subdomain-resolution middleware). The constitution already names a
 * validated X-Tenant-ID as a first-class tenant-context source, so this
 * needs no schema change. Unresolvable tenant → 404 (anti-enumeration).
 */
class ProductController extends BaseController
{
    protected string $guard = 'user-api';

    public function __construct(
        protected ProductServiceInterface $productService,
    ) {
        // No auth middleware — storefront browsing is public (guests allowed).
        // When a user-api (or other scoped) guard IS authenticated, the
        // resolvedTenantId() method prefers the authenticated tenant_id.
        // Otherwise the validated X-Tenant-ID header supplies the scope.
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
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('product::app.products.not-found'),
                    404
                );
            }

            $product = Product::with(['translations', 'brand', 'categories', 'images', 'variants.attributeValues.attribute'])
                ->where('slug', $slug)
                ->where('tenant_id', $tenantId)
                ->published()
                ->firstOrFail();

            return $this->successResponse(new ProductResource($product));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Resolve the tenant id for storefront scoping.
     *
     * 1. If any scoped guard is authenticated, prefer that user's tenant_id
     *    (identical results to the pre-fix behavior for logged-in customers).
     * 2. Otherwise read X-Tenant-ID from the request header, validate it
     *    is a positive integer, and confirm the tenant exists and is active.
     * 3. Unresolvable tenant → null (caller returns 404).
     *
     * tenant_id never comes from the request body (Constitution Principle I).
     */
    protected function resolvedTenantId(): ?int
    {
        // Prefer authenticated user's tenant_id when a scoped guard is active.
        foreach (['user-api', 'tenant-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $tenantId = Auth::guard($guard)->user()->tenant_id;
                if ($tenantId !== null) {
                    return (int) $tenantId;
                }
            }
        }

        // Fallback: validated public X-Tenant-ID header.
        $raw = $request()->header('X-Tenant-ID');

        if ($raw === null || $raw === '') {
            return null;
        }

        if (! ctype_digit($raw)) {
            return null;
        }

        $tenantId = (int) $raw;

        if ($tenantId <= 0) {
            return null;
        }

        // Confirm the tenant exists and is active.
        $tenant = DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->first();

        return $tenant ? $tenantId : null;
    }
}
