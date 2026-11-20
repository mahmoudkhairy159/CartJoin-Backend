<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Models\FeatureFlag;

class FeatureFlagRepository extends CustomBaseRepository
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

    public function findPlatformWide(string $key): ?FeatureFlag
    {
        return $this->model->newQuery()
            ->where('key', $key)
            ->whereNull('tenant_id')
            ->first();
    }

    public function findForTenant(string $key, int $tenantId): ?FeatureFlag
    {
        return $this->model->newQuery()
            ->where('key', $key)
            ->where('tenant_id', $tenantId)
            ->first();
    }

    /**
     * Upsert a flag row for a key, either platform-wide ($tenantId = null) or
     * for one tenant.
     *
     * The platform-wide branch deliberately does NOT use updateOrCreate: the
     * `unique(tenant_id, key)` index does not constrain NULL tenant_id rows
     * (SQL treats NULLs as distinct), so uniqueness of the platform row is
     * enforced here instead.
     */
    public function upsert(string $key, bool $isEnabled, ?int $tenantId = null): FeatureFlag
    {
        $flag = $tenantId === null
            ? $this->findPlatformWide($key)
            : $this->findForTenant($key, $tenantId);

        if ($flag === null) {
            $flag = $this->model->newInstance([
                'key' => $key,
                'tenant_id' => $tenantId,
            ]);
        }

        $flag->is_enabled = $isEnabled;
        $flag->save();

        return $flag;
    }
}
