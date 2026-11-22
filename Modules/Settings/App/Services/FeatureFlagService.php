<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;
use Modules\Settings\App\Models\FeatureFlag;
use Modules\Settings\App\Repositories\FeatureFlagRepository;
use Modules\Settings\App\Support\SettingsAuditLogger;
use Modules\Settings\App\Support\SettingsRegistry;
use Modules\Tenant\App\Models\Tenant;

/**
 * Boolean feature flags (REQ-032-005).
 *
 * Evaluation order: tenant override → platform-wide row → registry default.
 * Model changes invalidate each applicable flag scope after commit.
 */
class FeatureFlagService implements FeatureFlagServiceInterface
{
    public function __construct(
        protected FeatureFlagRepository $featureFlagRepository,
        protected SettingsAuditLogger $auditLogger,
        protected ReferenceDataCache $cache,
    ) {}

    public function isEnabled(string $key, ?int $tenantId = null, mixed $actor = null): bool
    {
        if (! SettingsRegistry::has(SettingsRegistry::SCOPE_FEATURE_FLAGS, $key)) {
            // An unregistered flag is off, never on — a typo'd key must not
            // silently enable a gated feature.
            return false;
        }

        if ($tenantId !== null) {
            $override = $this->cache->remember(
                'feature-flags', $tenantId, $key,
                fn (): ?bool => $this->featureFlagRepository->findForTenant($key, $tenantId)?->is_enabled,
            );

            if ($override !== null) {
                return $override;
            }
        }

        $platform = $this->cache->remember(
            'feature-flags', null, $key,
            fn (): ?bool => $this->featureFlagRepository->findPlatformWide($key)?->is_enabled,
        );

        return $platform ?? SettingsRegistry::featureFlagDefault($key);
    }

    public function list(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        return $this->featureFlagRepository->listPage($search, $perPage);
    }

    public function counts(string $search = ''): array
    {
        return $this->featureFlagRepository->counts($search);
    }

    public function set(string $key, bool $isEnabled, ?int $tenantId = null): FeatureFlag
    {
        return DB::transaction(function () use ($key, $isEnabled, $tenantId): FeatureFlag {
            if (! SettingsRegistry::has(SettingsRegistry::SCOPE_FEATURE_FLAGS, $key)) {
                throw ValidationException::withMessages([
                    'key' => __('settings::app.validation.unknown-flag', ['key' => $key]),
                ]);
            }
            if ($tenantId !== null && ! $this->featureFlagRepository->tenantExistsForWrite($tenantId)) {
                throw (new ModelNotFoundException)->setModel(Tenant::class, [$tenantId]);
            }

            [$flag, $old] = $this->featureFlagRepository->upsert($key, $isEnabled, $tenantId);

            if ($old !== $isEnabled) {
                DB::afterCommit(fn () => $this->auditLogger->logWrite('feature_flag', $tenantId, [
                    $key => ['old' => $old, 'new' => $isEnabled],
                ]));
            }

            return $flag;
        }, 3);
    }
}
