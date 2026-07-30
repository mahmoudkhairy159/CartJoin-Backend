<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Illuminate\Support\Collection;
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
     * Every flag row, platform-wide rows first within each key.
     *
     * Named listAll() rather than all() — Prettus' BaseRepository already
     * declares `all($columns = ['*'])` and overriding it with a different
     * signature is a fatal incompatibility.
     *
     * @return Collection<int, FeatureFlag>
     */
    public function listAll(): Collection
    {
        return $this->model->newQuery()
            ->orderBy('key')
            ->orderByRaw('tenant_id IS NOT NULL')
            ->get();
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
