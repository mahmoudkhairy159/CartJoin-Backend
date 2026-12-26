<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Contracts;

use Illuminate\Support\Collection;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

interface RecommendationRankingRepositoryInterface
{
    public function trending(int $tenantId, int $buffer): Collection;

    public function bestsellers(int $tenantId, array $categoryIds, int $buffer): Collection;

    public function dailyMetrics(int $tenantId, ?RecommendationRail $rail, int $days): Collection;
}
