<?php

declare(strict_types=1);

namespace Modules\Search\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Filters\ProductFilter;
use Modules\Product\App\Support\StorefrontProductProjection;
use Modules\Search\App\Contracts\SearchServiceInterface;
use Modules\Search\App\Jobs\LogSearchQueryJob;
use Modules\Search\App\Repositories\SearchQueryLogRepository;

class SearchService implements SearchServiceInterface
{
    public function __construct(
        protected ProductServiceInterface $productService,
        protected SearchQueryLogRepository $searchQueryLogRepository,
    ) {}

    /**
     * Search published products by keyword with optional filters.
     *
     * Builds a filter payload for ProductService::getAll() that reuses
     * Product's existing ProductFilter machinery (searchContent, relevance,
     * categoryId, brandId, minPrice, maxPrice, inStock, published).
     * Dispatches LogSearchQueryJob after computing the paginator so the
     * search response is never blocked by the log write.
     */
    public function searchProducts(int $tenantId, string $query, array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $applied = $this->normalizeFilters($filters);

        // tenantId/published are forced last: a caller can never widen the
        // scope past the resolved tenant or reach unpublished catalog.
        $productFilters = $applied + [
            'searchContent' => $query,
            'relevance' => $query,
        ];
        $productFilters['tenantId'] = $tenantId;
        $productFilters['published'] = true;
        // Catalog search shares the shop's category semantics (descendants included).
        $productFilters['categoryIncludeDescendants'] = true;

        $paginator = $this->productService->getAll(
            filters: $productFilters,
            with: StorefrontProductProjection::CARD_RELATIONS,
            selected: StorefrontProductProjection::CARD_COLUMNS,
            perPage: $perPage,
        );

        // Dispatch async log — does not block the response. Only the filters
        // that actually reached the query are recorded, so the analytics rows
        // describe the search that ran rather than the raw querystring.
        LogSearchQueryJob::dispatch(
            tenantId: $tenantId,
            query: $query,
            resultCount: $paginator->total(),
            filters: $applied,
        );

        return $paginator;
    }

    /**
     * Retrieve one tenant's search query log.
     */
    public function getTenantQueryLog(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $filters['tenantId'] = $tenantId;

        return $this->getQueryLog($filters, $perPage);
    }

    /**
     * Retrieve search query logs across any/all tenants (admin surface only).
     */
    public function getQueryLog(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->searchQueryLogRepository
            ->getAll($filters)
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Keep only the filters Search supports, in the shape ProductFilter wants.
     *
     * inStock is forwarded only when truthy: ProductFilter::inStock() ignores
     * its argument and always narrows to products with an active variant, so
     * passing inStock=0 through would silently filter rather than no-op.
     */
    private function normalizeFilters(array $filters): array
    {
        $applied = [];

        // Multi-value id filters: one id, an array or a comma list. A single
        // id keeps its historical int shape (also in the query log).
        foreach (['categoryId', 'brandId', 'vendorId', 'attributeValueId'] as $key) {
            $ids = ProductFilter::idList($filters[$key] ?? null);
            if ($ids !== []) {
                $applied[$key] = count($ids) === 1 ? $ids[0] : $ids;
            }
        }

        if (isset($filters['minRating']) && $filters['minRating'] !== '') {
            $applied['minRating'] = (int) $filters['minRating'];
        }

        foreach (['minPrice', 'maxPrice'] as $key) {
            if (isset($filters[$key]) && $filters[$key] !== '' && is_numeric($filters[$key])) {
                $applied[$key] = $filters[$key];
            }
        }

        if (filter_var($filters['inStock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $applied['inStock'] = true;
        }

        return $applied;
    }
}
