<?php

declare(strict_types=1);

namespace Modules\Banner\App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Modules\Banner\App\Models\Banner;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

class BannerRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Banner::class;
    }

    /**
     * Map of [ requestInputName => modelAttributeName ] for file uploads.
     * Banners accept both a desktop and a mobile image.
     */
    public function fileFields(): array
    {
        return [
            'image' => 'image',
            'mobile_image' => 'mobile_image',
        ];
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    /**
     * Toggle the is_active status of a banner.
     */
    public function toggleIsActive(int $id): bool
    {
        $banner = $this->model->findOrFail($id);

        return $banner->update(['is_active' => ! $banner->is_active]);
    }

    /**
     * Schedule-aware active banners for a tenant + placement, ordered for
     * storefront rendering. Used by the cached public endpoint.
     */
    public function getActiveForPlacement(int $tenantId, int $placementValue): Collection
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('placement', $placementValue)
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->orderBy('sort_order')
            ->with(['translations'])
            ->get();
    }
}
