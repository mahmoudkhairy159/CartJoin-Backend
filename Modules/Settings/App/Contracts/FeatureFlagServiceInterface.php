<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Settings\App\Models\FeatureFlag;

interface FeatureFlagServiceInterface
{
    /**
     * Evaluate a flag: tenant-specific override first, then the platform-wide
     * row, then the registry default (REQ-032-005).
     *
     * $actor is accepted for forward compatibility with actor-targeted
     * rollouts; v1 flags are boolean and actor-independent.
     */
    public function isEnabled(string $key, ?int $tenantId = null, mixed $actor = null): bool;

    /**
     * Every flag row (platform-wide and per-tenant overrides).
     *
     * @return Collection<int, FeatureFlag>
     */
    public function all(): Collection;

    /**
     * Flip a flag platform-wide ($tenantId = null) or for one tenant, and
     * invalidate the affected cache entries.
     */
    public function set(string $key, bool $isEnabled, ?int $tenantId = null): FeatureFlag;
}
