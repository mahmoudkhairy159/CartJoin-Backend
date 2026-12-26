<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Storefront\App\Contracts\StorefrontSettingsRepositoryInterface;
use Modules\Storefront\App\Models\StorefrontSettings;

/**
 * Data access for the `storefront_settings` table.
 *
 * Every tenant-scoped query funnels through this class rather than being
 * scattered across controllers, so adopting a global tenant scope later is a
 * change here and nowhere else (constitution — "centralize tenant filtering in
 * the Repository").
 */
class StorefrontSettingsRepository extends CustomBaseRepository implements StorefrontSettingsRepositoryInterface
{
    public function model(): string
    {
        return StorefrontSettings::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findByTenantId(int $tenantId): ?StorefrontSettings
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)->first();
    }

    public function legacyGuestCheckoutDefault(int $tenantId): int
    {
        return (int) (DB::table('tenant_settings')->where('tenant_id', $tenantId)->value('allow_guest_checkout') ?? 1);
    }

    public function mirrorGuestCheckoutToLegacy(int $tenantId, int $enabled): bool
    {
        return DB::table('tenant_settings')->where('tenant_id', $tenantId)
            ->where('allow_guest_checkout', '!=', $enabled)
            ->update(['allow_guest_checkout' => $enabled]) > 0;
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Create a default row for a tenant.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForTenant(int $tenantId, array $attributes = []): StorefrontSettings
    {
        // tenant_id is stamped from the caller's resolved context and can
        // never be overridden by a stray key in $attributes.
        $settings = $this->model->newQuery()->create(
            array_merge($attributes, ['tenant_id' => $tenantId])
        );
        if (! $settings->exists) {
            throw new \RuntimeException('StorefrontSettings write was rejected.');
        }

        return $settings;
    }

    /**
     * Update one tenant's row. Returns null when the tenant has no row yet.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateForTenant(int $tenantId, array $attributes): ?StorefrontSettings
    {
        $settings = $this->findByTenantId($tenantId);

        if ($settings === null) {
            return null;
        }

        // tenant_id can never be overwritten by the body (Principle I).
        unset($attributes['tenant_id']);

        if (! $settings->update($attributes)) {
            throw new \RuntimeException('StorefrontSettings write was rejected.');
        }

        return $settings->refresh();
    }
}
