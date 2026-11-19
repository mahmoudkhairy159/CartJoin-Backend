<?php

declare(strict_types=1);

namespace Modules\Banner\App\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface BannerServiceInterface extends BaseServiceInterface
{
    /**
     * Get active banners for a placement on a tenant (schedule-aware).
     *
     * @param  string  $placement  Machine key (e.g. "homepage_hero").
     * @param  int  $tenantId  Resolved tenant context — never client-supplied.
     */
    public function getActiveBanners(string $placement, int $tenantId, ?CarbonInterface $at = null): Collection;

    /** @param list<BannerPlacement> $placements */
    public function nextStartAt(array $placements, int $tenantId, CarbonInterface $at): ?string;

    public function findActiveBanner(int $bannerId, BannerPlacement $placement, int $tenantId): ?Banner;

    public function hasPendingPublication(int $tenantId): bool;

    /** @return list<array<string, mixed>> */
    public function previewBanners(int $tenantId): array;

    /** Publish pending banners within the Storefront Design write transaction. */
    public function publishPending(int $tenantId): void;

    /**
     * Toggle the is_active flag of a banner.
     */
    public function toggleIsActive(int $id): bool;
}
