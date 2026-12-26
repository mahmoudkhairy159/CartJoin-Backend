<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

use Illuminate\Support\Collection;

interface RecommendationCatalogRepositoryInterface
{
    public function ownsProducts(int $tenantId, array $productIds): bool;

    public function isPublicProduct(int $productId, int $tenantId): bool;

    public function publishableIds(Collection $ids, int $tenantId): Collection;

    public function vendorApprovedIds(Collection $ids, int $tenantId): Collection;

    public function stockedIds(Collection $ids, int $tenantId): Collection;

    public function cards(Collection $ids, int $tenantId, string $locale): Collection;

    public function userPurchasedProductIds(int $userId, int $tenantId, int $historyDays): Collection;

    public function categoryIds(int $tenantId, Collection $productIds): Collection;

    public function ownsCategory(int $tenantId, int $categoryId): bool;

    public function personalizedScores(int $tenantId, Collection $categoryIds, Collection $purchasedProductIds, int $buffer): Collection;
}
