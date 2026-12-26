<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Models\ProductRelation;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;

interface RecommendationServiceInterface extends BaseServiceInterface
{
    public function isPublicProduct(int $productId, int $tenantId): bool;

    /**
     * Browse rails — all live-filtered (REQ-070-001) + exclusion-applied.
     *
     * Each returns a Collection of product arrays
     * (id, name, slug, price, image, score) for the resource layer.
     */
    public function forProduct(int $productId, int $tenantId, ?RecommendationPlacement $placement = null, ?int $limit = null): Collection;

    public function frequentlyBoughtTogether(int $productId, int $tenantId, ?int $limit = null): Collection;

    public function trending(int $tenantId, ?int $limit = null): Collection;

    public function recentlyViewed(int $tenantId, ?int $userId, ?string $sessionId = null, ?int $limit = null): Collection;

    public function personalized(int $userId, int $tenantId, ?int $limit = null): Collection;

    public function bestsellersForCategory(int $tenantId, int $categoryId, ?int $limit = null): Collection;

    /**
     * Telemetry — queued, never sync in the serve path (REQ-070-010).
     */
    public function recordView(int $productId, int $tenantId, ?int $userId, ?string $sessionId = null): void;

    public function recordImpression(int $productId, int $tenantId, RecommendationRail $rail, string $event = 'impression'): void;

    /**
     * Tenant curation — overrides computed scores; pins still live-filtered.
     */
    public function pin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null, int $sortOrder = 0): ProductRelation;

    public function unpin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null): void;

    public function listPins(int $tenantId, int $perPage): LengthAwarePaginator;

    public function exclude(int $productId, RecommendationExclusionScope $scope, int $tenantId): RecommendationExclusion;

    public function removeExclusion(int $productId, RecommendationExclusionScope $scope, int $tenantId): void;

    public function listExclusions(int $tenantId, int $perPage): LengthAwarePaginator;

    /**
     * @return array{rail?: RecommendationRail, days?: int}
     */
    public function performance(int $tenantId, ?RecommendationRail $rail = null, ?int $days = 30): array;
}
