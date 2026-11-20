<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
     * Page of platform-wide and tenant flag rows.
     */
    public function list(string $search = '', int $perPage = 20): LengthAwarePaginator;

    public function counts(string $search = ''): array;

    /**
     * Flip a flag platform-wide ($tenantId = null) or for one tenant, and
     * invalidate the affected cache entries.
     */
    public function set(string $key, bool $isEnabled, ?int $tenantId = null): FeatureFlag;
}
