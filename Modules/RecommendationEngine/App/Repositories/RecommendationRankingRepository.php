<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\RecommendationEngine\App\Contracts\RecommendationRankingRepositoryInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Models\RecommendationMetric;
use Modules\RecommendationEngine\App\Models\RecommendationRanking;

class RecommendationRankingRepository extends CustomBaseRepository implements RecommendationRankingRepositoryInterface
{
    public function model(): string
    {
        return RecommendationRanking::class;
    }

    public function trending(int $tenantId, int $buffer): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('rail', RecommendationRail::TRENDING->value)->whereNull('scope_key')
            ->orderBy('rank')->limit($buffer)->toBase()->pluck('score', 'product_id');
    }

    public function bestsellers(int $tenantId, array $categoryIds, int $buffer): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->where('rail', RecommendationRail::BESTSELLER->value)
            ->whereIn('scope_key', array_map('strval', $categoryIds))
            ->orderBy('rank')->limit($buffer)->toBase()->pluck('score', 'product_id');
    }

    public function dailyMetrics(int $tenantId, ?RecommendationRail $rail, int $days): Collection
    {
        return RecommendationMetric::query()->where('tenant_id', $tenantId)
            ->when($rail, fn ($query) => $query->where('rail', $rail->value))
            ->where('day', '>=', now()->subDays($days)->toDateString())
            ->select('rail', 'day')->selectRaw('SUM(impressions) AS impressions, SUM(clicks) AS clicks')
            ->groupBy('rail', 'day')->orderBy('day')->toBase()->get();
    }
}
