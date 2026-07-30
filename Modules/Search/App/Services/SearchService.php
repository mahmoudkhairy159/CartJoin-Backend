<?php

declare(strict_types=1);

namespace Modules\Search\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Product\App\Contracts\ProductServiceInterface;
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
        $productFilters = [
            'tenantId' => $tenantId,
            'published' => true,
            'searchContent' => $query,
            'relevance' => $query,
        ];

        if (! empty($filters['categoryId'])) {
            $productFilters['categoryId'] = $filters['categoryId'];
        }

        if (! empty($filters['brandId'])) {
            $productFilters['brandId'] = $filters['brandId'];
        }

        if (isset($filters['minPrice']) && $filters['minPrice'] !== '') {
            $productFilters['minPrice'] = $filters['minPrice'];
        }

        if (isset($filters['maxPrice']) && $filters['maxPrice'] !== '') {
            $productFilters['maxPrice'] = $filters['maxPrice'];
        }

        if (! empty($filters['inStock'])) {
            $productFilters['inStock'] = true;
        }

        $paginator = $this->productService->getAll(
            filters: $productFilters,
            with: ['translations', 'brand', 'categories', 'images', 'variants'],
            perPage: $perPage,
        );

        // Dispatch async log — does not block the response.
        LogSearchQueryJob::dispatch(
            tenantId: $tenantId,
            query: $query,
            resultCount: $paginator->total(),
            filters: $filters,
        );

        return $paginator;
    }

    /**
     * Retrieve search query logs for the given tenant, with optional filters.
     */
    public function getQueryLog(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->searchQueryLogRepository
            ->getAll($filters)
            ->paginate($perPage);
    }

    /**
     * Retrieve search query logs across all tenants (admin surface).
     */
    public function getAllQueryLogs(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->searchQueryLogRepository
            ->getAll($filters)
            ->paginate($perPage);
    }
}
