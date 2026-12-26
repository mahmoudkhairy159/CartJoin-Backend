<?php

declare(strict_types=1);

namespace Modules\Banner\App\Contracts;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;

interface BannerRepositoryInterface extends CrudRepositoryInterface
{
    public function toggleIsActive(int $id, bool $canPublish = true): bool;

    public function hasPendingPublication(int $tenantId): bool;

    public function previewBanners(int $tenantId): Collection;

    public function publishPending(int $tenantId, Closure $validate): void;

    public function getActiveForPlacement(int $tenantId, int $placementValue, ?int $bannerId = null, ?CarbonInterface $at = null): Collection;

    public function nextStartAt(int $tenantId, array $placements, CarbonInterface $at): ?CarbonInterface;
}
