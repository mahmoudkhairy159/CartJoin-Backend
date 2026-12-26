<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Settings\App\Contracts\FeatureFlagRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;

/**
 * Read-only archive of retired feature flag rows.
 *
 * @deprecated Use FeaturePolicyServiceInterface for entitlements and FeatureReleaseServiceInterface for rollout gates.
 */
class FeatureFlagService implements FeatureFlagServiceInterface
{
    public function __construct(protected FeatureFlagRepositoryInterface $featureFlagRepository) {}

    public function list(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        return $this->featureFlagRepository->listPage($search, $perPage);
    }

    public function counts(string $search = ''): array
    {
        return $this->featureFlagRepository->counts($search);
    }
}
