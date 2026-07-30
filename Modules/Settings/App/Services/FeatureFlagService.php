<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;
use Modules\Settings\App\Models\FeatureFlag;
use Modules\Settings\App\Repositories\FeatureFlagRepository;
use Modules\Settings\App\Support\SettingsAuditLogger;
use Modules\Settings\App\Support\SettingsCacheKeys;
use Modules\Settings\App\Support\SettingsRegistry;

/**
 * Boolean feature flags (REQ-032-005).
 *
 * Evaluation order: tenant override → platform-wide row → registry default.
 * isEnabled() is designed for hot paths, so it is cache-served and never
 * touches the DB once warm (documentation/modules/settings.md Risks — "must
 * be O(1) cached, no DB hit per request").
 */
class FeatureFlagService implements FeatureFlagServiceInterface
{
    public function __construct(
        protected FeatureFlagRepository $featureFlagRepository,
        protected SettingsAuditLogger $auditLogger,
    ) {}

    public function isEnabled(string $key, ?int $tenantId = null, mixed $actor = null): bool
    {
        if (! SettingsRegistry::has(SettingsRegistry::SCOPE_FEATURE_FLAGS, $key)) {
            // An unregistered flag is off, never on — a typo'd key must not
            // silently enable a gated feature.
            return false;
        }

        if ($tenantId !== null) {
            $override = Cache::remember(
                SettingsCacheKeys::featureFlag($key, $tenantId),
                SettingsCacheKeys::TTL_SECONDS,
                fn (): ?bool => $this->featureFlagRepository->findForTenant($key, $tenantId)?->is_enabled,
            );

            if ($override !== null) {
                return $override;
            }
        }

        $platform = Cache::remember(
            SettingsCacheKeys::featureFlag($key),
            SettingsCacheKeys::TTL_SECONDS,
            fn (): ?bool => $this->featureFlagRepository->findPlatformWide($key)?->is_enabled,
        );

        return $platform ?? SettingsRegistry::featureFlagDefault($key);
    }

    public function all(): Collection
    {
        return $this->featureFlagRepository->listAll();
    }

    public function set(string $key, bool $isEnabled, ?int $tenantId = null): FeatureFlag
    {
        $old = $tenantId === null
            ? $this->featureFlagRepository->findPlatformWide($key)?->is_enabled
            : $this->featureFlagRepository->findForTenant($key, $tenantId)?->is_enabled;

        $flag = $this->featureFlagRepository->upsert($key, $isEnabled, $tenantId);

        Cache::forget(SettingsCacheKeys::featureFlag($key, $tenantId));

        $this->auditLogger->logWrite('feature_flag', $tenantId, [
            $key => ['old' => $old, 'new' => $isEnabled],
        ]);

        return $flag;
    }
}
