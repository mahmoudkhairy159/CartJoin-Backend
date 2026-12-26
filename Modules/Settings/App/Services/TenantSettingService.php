<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingRepositoryInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Support\SettingsAuditLogger;
use Modules\Settings\App\Support\SettingsRegistry;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Tenant-scope settings (REQ-032-002, 003, 006, 007).
 *
 * Every method takes an explicit `$tenantId` that its caller resolved from
 * guard context — this service never reads the request body or the auth
 * container itself, which keeps the tenant-isolation invariant checkable at
 * one layer (the controller) instead of two.
 */
class TenantSettingService implements TenantSettingServiceInterface
{
    public function __construct(
        protected TenantSettingRepositoryInterface $tenantSettingRepository,
        protected PlatformSettingServiceInterface $platformSettingService,
        protected SettingsAuditLogger $auditLogger,
        protected ReferenceDataCache $cache,
        protected SettingRevisions $revisions,
    ) {}

    public function walletSpendLimitPercent(int $tenantId, bool $lock = false): int
    {
        return $this->tenantSettingRepository->walletSpendLimitPercent($tenantId, $lock);
    }

    public function findByTenantId(int $tenantId): ?TenantSetting
    {
        $cached = $this->cache->remember(
            'tenant-settings', $tenantId, 'all',
            fn (): ?array => $this->tenantSettingRepository->findByTenantId($tenantId)?->getAttributes(),
        );

        if ($cached === null) {
            return null;
        }

        $setting = (new TenantSetting)->newFromBuilder($cached);
        if (app()->bound(StorefrontSettingsServiceInterface::class)) {
            $setting->allow_guest_checkout = app(StorefrontSettingsServiceInterface::class)->guestCheckoutPreference($tenantId) ?? $setting->allow_guest_checkout;
        }

        return $setting;
    }

    public function update(int $tenantId, array $values, ?int $expectedRevision = null): ?array
    {
        return DB::transaction(function () use ($tenantId, $values, $expectedRevision): ?array {
            if (! $this->tenantSettingRepository->lockTenant($tenantId)) {
                return null;
            }

            $existing = $this->findByTenantId($tenantId);

            if ($existing === null) {
                return null;
            }

            $head = $this->revisions->lock('tenant', $tenantId, $expectedRevision);

            if (array_key_exists('vendor_marketplace_enabled', $values)) {
                app(CommercePolicyInterface::class)->assertModeChange($tenantId, (bool) $values['vendor_marketplace_enabled']);
            }
            $normalized = [];
            $diff = [];

            foreach ($values as $key => $value) {
                if (! SettingsRegistry::has(SettingsRegistry::SCOPE_TENANT, $key)) {
                    continue;
                }

                // Booleans arrive as true/false (an export payload) or 1/0 (a
                // hand-written PUT); both are normalised to '1'/'0' so the
                // tinyint column and the audit diff agree on one form.
                $type = SettingsRegistry::type(SettingsRegistry::SCOPE_TENANT, $key);
                $normalized[$key] = $type?->normalizeForStorage($value) ?? $value;

                $diff[$key] = [
                    'old' => $existing->getAttribute($key),
                    'new' => $normalized[$key],
                ];
            }

            $storefrontGuestUpdate = array_key_exists('allow_guest_checkout', $normalized) && app()->bound(StorefrontSettingsServiceInterface::class);
            if ($storefrontGuestUpdate) {
                unset($normalized['allow_guest_checkout']);
            }

            if ($normalized !== []) {
                $this->tenantSettingRepository->updateForTenant($tenantId, $normalized);
            }

            $tenantDiff = array_intersect_key($diff, $normalized);
            $changes = [];
            $shippingChanged = false;
            foreach ($tenantDiff as $key => $change) {
                $type = SettingsRegistry::type(SettingsRegistry::SCOPE_TENANT, $key);
                if ($type?->normalizeForStorage($change['old']) !== $change['new']) {
                    $changes[$key] = $change;
                    $shippingChanged = $shippingChanged || str_starts_with($key, 'shipping_origin_');
                }
            }
            if ($shippingChanged) {
                $changes += array_filter($tenantDiff, static fn (string $key): bool => str_starts_with($key, 'shipping_origin_'), ARRAY_FILTER_USE_KEY);
            }
            $this->revisions->record($head, $changes);

            if ($storefrontGuestUpdate) {
                app(StorefrontSettingsServiceInterface::class)->update(['guest_checkout_enabled' => (bool) $diff['allow_guest_checkout']['new']], $tenantId);
            }
            DB::afterCommit(fn () => $this->auditLogger->logWrite('tenant', $tenantId, $tenantDiff));

            return $diff;
        });
    }

    public function provision(int $tenantId): TenantSetting
    {
        $existing = $this->tenantSettingRepository->findByTenantId($tenantId);

        if ($existing !== null) {
            return $existing;
        }

        return $this->tenantSettingRepository->createForTenant(
            $tenantId,
            $this->platformSettingService->tenantDefaults()
        );

    }

    public function backfillMissing(): int
    {
        $created = 0;

        foreach ($this->tenantSettingRepository->tenantIdsMissingSettings() as $tenantId) {
            $this->provision($tenantId);
            $created++;
        }

        return $created;
    }

    /**
     * The payload format's version. Bump it whenever the shape of `settings`
     * changes incompatibly; import rejects a version it does not understand
     * rather than silently misapplying an old payload.
     */
    public const EXPORT_VERSION = 1;

    public function export(int $tenantId): ?array
    {
        $setting = $this->findByTenantId($tenantId);

        if ($setting === null) {
            return null;
        }

        $settings = [];

        // Iterating the REGISTRY (not the row) is what makes the payload safe
        // to move between tenants: identity columns (id, tenant_id), audit
        // columns and the unregistered logo/favicon file paths are structurally
        // incapable of appearing here, rather than relying on a blocklist that
        // a future column could slip past.
        foreach (SettingsRegistry::keys(SettingsRegistry::SCOPE_TENANT) as $key) {
            $type = SettingsRegistry::type(SettingsRegistry::SCOPE_TENANT, $key);
            $value = $setting->getAttribute($key);

            $settings[$key] = $type === null || $value === null
                ? $value
                : $type->cast((string) $value);
        }

        return [
            'version' => self::EXPORT_VERSION,
            'exported_at' => now()->toIso8601String(),
            'source_tenant_id' => $tenantId,
            'settings' => $settings,
        ];
    }

    public function import(int $tenantId, array $settings): ?array
    {
        // Import is an update of many keys at once, not a distinct write path:
        // reusing update() means the transaction, cache invalidation, audit
        // entry and registry filtering are all identical to a normal write, so
        // there is no second code path to keep in sync.
        return $this->update($tenantId, $settings);
    }
}
