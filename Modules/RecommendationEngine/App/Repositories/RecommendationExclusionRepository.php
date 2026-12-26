<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\RecommendationEngine\App\Contracts\RecommendationExclusionRepositoryInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;

class RecommendationExclusionRepository extends CustomBaseRepository implements RecommendationExclusionRepositoryInterface
{
    public function model(): string
    {
        return RecommendationExclusion::class;
    }

    public function excludedIds(int $tenantId, Collection $ids, RecommendationExclusionScope $scope): Collection
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->whereIn('scope', [RecommendationExclusionScope::ALL->value, $scope->value])
            ->whereIn('product_id', $ids)->pluck('product_id')->map(static fn ($id): int => (int) $id);
    }

    public function saveExclusion(int $tenantId, int $productId, RecommendationExclusionScope $scope): RecommendationExclusion
    {
        return RecommendationExclusion::updateOrCreate([
            'tenant_id' => $tenantId, 'product_id' => $productId, 'scope' => $scope->value,
        ]);
    }

    public function removeExclusion(int $tenantId, int $productId, RecommendationExclusionScope $scope): void
    {
        RecommendationExclusion::where('tenant_id', $tenantId)
            ->where('product_id', $productId)
            ->where('scope', $scope->value)
            ->delete();
    }

    public function listExclusions(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return RecommendationExclusion::where('tenant_id', $tenantId)
            ->whereHas('product', fn ($product) => $product->where('products.tenant_id', $tenantId))
            ->with(['product' => fn ($product) => $product->where('products.tenant_id', $tenantId)
                ->select('products.id')->with('translations:id,product_id,locale,name')])
            ->orderBy('id')
            ->paginate(ApiPagination::limit($perPage), ['id', 'product_id', 'scope']);
    }
}
