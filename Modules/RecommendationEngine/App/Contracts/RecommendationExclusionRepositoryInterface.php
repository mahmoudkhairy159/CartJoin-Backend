<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;

interface RecommendationExclusionRepositoryInterface
{
    public function excludedIds(int $tenantId, Collection $ids, RecommendationExclusionScope $scope): Collection;

    public function saveExclusion(int $tenantId, int $productId, RecommendationExclusionScope $scope): RecommendationExclusion;

    public function removeExclusion(int $tenantId, int $productId, RecommendationExclusionScope $scope): void;

    public function listExclusions(int $tenantId, int $perPage): LengthAwarePaginator;
}
