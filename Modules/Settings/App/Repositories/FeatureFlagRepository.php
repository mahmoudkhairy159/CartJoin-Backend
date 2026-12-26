<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Contracts\FeatureFlagRepositoryInterface;
use Modules\Settings\App\Models\FeatureFlag;

class FeatureFlagRepository extends CustomBaseRepository implements FeatureFlagRepositoryInterface
{
    public function model(): string
    {
        return FeatureFlag::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Platform-wide rows come first within each matching key.
     */
    public function listPage(string $search, int $perPage): LengthAwarePaginator
    {
        return $this->matching($search)
            ->orderBy('key')
            ->orderByRaw('tenant_id IS NOT NULL')
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->paginate(ApiPagination::limit($perPage, 20));
    }

    public function counts(string $search): array
    {
        $counts = $this->matching($search)->toBase()->selectRaw(
            'COUNT(CASE WHEN is_enabled = 1 THEN 1 END) AS enabled,
             COUNT(CASE WHEN tenant_id IS NULL THEN 1 END) AS platform,
             COUNT(CASE WHEN tenant_id IS NOT NULL THEN 1 END) AS tenant'
        )->first();

        return array_map('intval', (array) $counts);
    }

    private function matching(string $search): Builder
    {
        return $this->model->newQuery()
            ->when($search !== '', fn ($query) => $query->whereLike('key', '%'.$search.'%'));
    }
}
