<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Contracts\TenantSettingRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Data access for the pre-existing `tenant_settings` table.
 *
 * The MODEL stays owned by Modules/Tenant (it ships with the table); Settings
 * owns the behaviour around it. Every tenant-scoped query funnels through this
 * class rather than being scattered across controllers, so that adopting a
 * global tenant scope later is a change here and nowhere else
 * (CLAUDE.md — "centralize tenant filtering in the Repository").
 */
class TenantSettingRepository extends CustomBaseRepository implements TenantSettingRepositoryInterface
{
    public function model(): string
    {
        return TenantSetting::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function walletSpendLimitPercent(int $tenantId, bool $lock): int
    {
        return (int) ($this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($lock, fn ($query) => $query->sharedLock())
            ->value('wallet_spend_limit_percent') ?? 100);
    }

    public function findByTenantId(int $tenantId): ?TenantSetting
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createForTenant(int $tenantId, array $attributes): TenantSetting
    {
        // tenant_id is stamped from the caller's resolved context and can
        // never be overridden by a stray key in $attributes.
        $setting = $this->model->newInstance(array_merge($attributes, ['tenant_id' => $tenantId]));
        $this->saveSettings($setting);

        return $setting;
    }

    /**
     * Update one tenant's row. Returns null when the tenant has no row, so the
     * caller can map that to a 404 rather than silently creating one.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateForTenant(int $tenantId, array $attributes): ?TenantSetting
    {
        $setting = $this->findByTenantId($tenantId);

        if ($setting === null) {
            return null;
        }

        unset($attributes['tenant_id']);

        $this->saveSettings($setting->fill($attributes));

        return $setting->refresh();
    }

    /**
     * Tenant ids that have no settings row yet — the backfill command's input
     * (spec 032 Edge Cases: tenants provisioned before this module existed).
     *
     * @return array<int, int>
     */
    public function tenantIdsMissingSettings(): array
    {
        return Tenant::query()
            ->whereNotIn('id', $this->model->newQuery()->select('tenant_id'))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function lockTenant(int $tenantId): bool
    {
        return DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']) !== null;
    }

    public function saveSettings(TenantSetting $setting): void
    {
        if (! $setting->save()) {
            throw new \RuntimeException('Unable to persist tenant settings.');
        }
    }
}
