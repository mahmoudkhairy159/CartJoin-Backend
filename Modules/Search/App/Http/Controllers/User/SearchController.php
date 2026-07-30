<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\resources\User\Product\ProductCollection;
use Modules\Search\App\Contracts\SearchServiceInterface;
use Modules\Search\App\Http\Requests\User\Search\SearchProductsRequest;

/**
 * Storefront-facing search controller. Customers and guests search published
 * products scoped to the resolved tenant.
 *
 * Tenant scoping is resolved from an authenticated user's tenant_id when
 * present; otherwise from a validated public X-Tenant-ID header. This
 * deviates from the spec's "domain/subdomain" clarification because no
 * such mechanism exists in the codebase (no tenants.domain column, no
 * subdomain-resolution middleware). Unresolvable tenant → 404 (anti-enumeration).
 *
 * Duplicated from Product\User\ProductController::resolvedTenantId() — no
 * shared storefront tenant-context helper exists yet. A future centralization
 * candidate noted in the module doc.
 */
class SearchController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected SearchServiceInterface $searchService,
    ) {
        // No auth middleware — storefront search is public (guests allowed).
        Auth::setDefaultDriver($this->guard);
    }

    /**
     * Search published products by keyword, scoped to the resolved tenant.
     */
    public function searchProducts(SearchProductsRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('search::app.search.not-found'),
                    404
                );
            }

            $paginator = $this->searchService->searchProducts(
                tenantId: $tenantId,
                query: $request->validated('q'),
                filters: $request->only(['categoryId', 'brandId', 'minPrice', 'maxPrice', 'inStock']),
                perPage: (int) $request->get('per_page', 12),
            );

            return $this->successResponse(new ProductCollection($paginator));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Resolve the tenant id for storefront scoping.
     *
     * 1. If any scoped guard is authenticated, prefer that user's tenant_id.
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
        $raw = request()->header('X-Tenant-ID');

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
