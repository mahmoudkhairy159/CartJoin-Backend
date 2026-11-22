<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
            ->orderBy('id')
            ->first();
    }

    public function findForTenant(string $key, int $tenantId): ?FeatureFlag
    {
        return $this->model->newQuery()
            ->where('key', $key)
            ->where('tenant_id', $tenantId)
            ->first();
    }

    public function tenantExistsForWrite(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->sharedLock()->first(['id']) !== null;
    }

    /** @return array{0: FeatureFlag, 1: ?bool} */
    public function upsert(string $key, bool $isEnabled, ?int $tenantId = null): array
    {
        // Scope uniqueness also protects concurrent first writes. Use the model
        // so actor stamps and after-commit cache invalidation still run.
        $flag = $this->model->newQuery()->orderBy('id')->lockForUpdate()->firstOrCreate([
            'key' => $key,
            'tenant_id' => $tenantId,
        ], ['is_enabled' => $isEnabled]);

        $old = $flag->wasRecentlyCreated ? null : $flag->is_enabled;
        if (! $flag->wasRecentlyCreated && $old !== $isEnabled) {
            $flag->update(['is_enabled' => $isEnabled]);
        }

        return [$flag, $old];
    }
}
