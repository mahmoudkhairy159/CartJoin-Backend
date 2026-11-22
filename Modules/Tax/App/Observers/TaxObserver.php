<?php

declare(strict_types=1);

namespace Modules\Tax\App\Observers;

use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Tax\App\Contracts\TaxResolverInterface;
use Modules\Tax\App\Models\Tax;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Mirrors the tenant's effective tax rate onto `tenant_settings.tax_rate`.
 *
 * `taxes` stays the source of truth — this is a denormalised read cache so
 * storefront, pricing preview and vendor-terms callers can read one rate off
 * the settings row instead of re-running the resolver's "most recent active
 * row" query on every request.
 *
 * Recomputed (not incremented) after every write and delete, through the same
 * TaxResolverInterface that Pricing consumes, so the mirrored value can never
 * disagree with what the resolver would return. A tenant with no active tax
 * row settles back to 0.
 */
class TaxObserver
{
    public function __construct(
        private readonly TaxResolverInterface $taxResolver,
    ) {}

    public function saved(Tax $tax): void
    {
        $this->syncTenantRate((int) $tax->tenant_id);

        // A row that moved between tenants leaves the old tenant's mirrored
        // rate stale unless that tenant is recomputed too.
        $originalTenantId = (int) ($tax->getOriginal('tenant_id') ?? 0);

        if ($originalTenantId !== 0 && $originalTenantId !== (int) $tax->tenant_id) {
            $this->syncTenantRate($originalTenantId);
        }
    }

    public function deleted(Tax $tax): void
    {
        $this->syncTenantRate((int) $tax->tenant_id);
    }

    private function syncTenantRate(int $tenantId): void
    {
        if ($tenantId === 0) {
            return;
        }

        $rate = $this->taxResolver->resolveRate($tenantId) ?? '0';

        // withoutTimestamps(): a rate mirror is not a settings edit by an
        // actor, so it must not bump updated_at and look like configuration
        // drift in the settings audit trail.
        TenantSetting::withoutTimestamps(
            fn () => TenantSetting::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->update(['tax_rate' => $rate])
        );
        app(ReferenceDataCache::class)->invalidate('tenant-settings', $tenantId);
    }
}
