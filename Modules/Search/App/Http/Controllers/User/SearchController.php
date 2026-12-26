<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\resources\User\Product\ProductCollection;
use Modules\Search\App\Contracts\SearchServiceInterface;
use Modules\Search\App\Http\Requests\User\Search\SearchProductsRequest;

/**
 * Storefront-facing search controller. Customers and guests search published
 * products scoped to the resolved tenant.
 *
 * Tenant scoping comes only from canonical TenantContext. Unresolvable tenant
 * addresses are rejected by middleware before the controller runs.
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

            $validated = $request->validated();
            $currency = CatalogCurrency::resolve((int) ($validated['currency_id'] ?? 0));
            request()->attributes->set('catalog_display_currency', $currency);

            $paginator = $this->searchService->searchProducts(
                tenantId: $tenantId,
                query: (string) $validated['q'],
                filters: $currency->bounds($validated),
                perPage: (int) ($validated['per_page'] ?? 12),
                preview: (bool) ($validated['preview'] ?? false),
            );

            return $this->successResponse(new ProductCollection($paginator))->header('Cache-Control', 'private, no-store');
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
