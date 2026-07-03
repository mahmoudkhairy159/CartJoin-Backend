<?php

declare(strict_types=1);

namespace Modules\Banner\App\Contracts;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface BannerServiceInterface extends BaseServiceInterface
{
    /**
     * Get active banners for a placement on a tenant (schedule-aware).
     * Results are cached per tenant+placement with a 10-minute TTL.
     *
     * @param  string  $placement  Machine key (e.g. "homepage_hero").
     * @param  int  $tenantId  Resolved tenant context — never client-supplied.
     */
    public function getActiveBanners(string $placement, int $tenantId): Collection;

    /**
     * Invalidate the cached banners for a tenant. Flushes every placement
     * since the affected banner may have changed placement.
     */
    public function clearBannerCache(int $tenantId, ?string $placement = null): void;

    /**
     * Toggle the is_active flag of a banner.
     */
    public function toggleIsActive(int $id): bool;
}
