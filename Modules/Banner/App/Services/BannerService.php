<?php

declare(strict_types=1);

namespace Modules\Banner\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Repositories\BannerRepository;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;

class BannerService extends BaseService implements BannerServiceInterface
{
    /** Cache TTL in minutes — matches banner.md spec. */
    public const CACHE_TTL_MINUTES = 10;

    public function __construct(
        protected BannerRepository $bannerRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->bannerRepository;
    }

    /**
     * Create a banner. Tenant identity is never trusted from the request
     * body for scoped guards — it is stamped from the authenticated user.
     *
     * Admin carve-out (Principle I exception): Platform Admin is the one
     * legitimate cross-tenant writer. Admin create supplies a validated
     * `tenant_id` from the request body, which is passed straight through
     * to the repository. This is a documented, sanctioned exception — not
     * a tenant-isolation leak.
     */
    public function createOne(array $data): Model
    {
        if ($this->currentGuardIsAdmin()) {
            // Admin is global; the request must supply a validated tenant_id.
            $banner = parent::createOne($data);
            $this->clearBannerCache((int) $banner->tenant_id);

            return $banner;
        }

        // Tenant/User surface: strip any client-supplied tenant_id
        // and stamp it from the authenticated user.
        unset($data['tenant_id']);

        $tenantId = $this->resolvedTenantId();
        if ($tenantId === null) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        $data['tenant_id'] = $tenantId;

        $banner = parent::createOne($data);
        $this->clearBannerCache((int) $banner->tenant_id);

        return $banner;
    }

    /**
     * Update a banner and invalidate its tenant's cached placements.
     *
     * The record is resolved through findOneById() first so a missing id
     * raises the standard "not found" exception (→ 404) rather than falling
     * through to the repository's generic update failure (→ 500).
     */
    public function updateOne(array $data, int $id): bool
    {
        // Capture tenant before mutation so cache can be cleared afterwards.
        $tenantId = (int) $this->findOneById($id)->tenant_id;

        $updated = parent::updateOne($data, $id);

        if ($updated && $tenantId) {
            $this->clearBannerCache($tenantId);
        }

        return $updated;
    }

    /**
     * Delete a banner and invalidate its tenant's cached placements.
     * Missing ids surface as "not found" (→ 404), see updateOne().
     */
    public function deleteOne(int $id): bool
    {
        $tenantId = (int) $this->findOneById($id)->tenant_id;

        $deleted = parent::deleteOne($id);

        if ($deleted && $tenantId) {
            $this->clearBannerCache($tenantId);
        }

        return $deleted;
    }

    /**
     * Flip a banner's is_active flag.
     *
     * The record is loaded first so a missing id raises the standard
     * "not found" exception (→ 404) instead of the repository's
     * ModelNotFoundException (→ 500), and so the tenant is known without a
     * second lookup after the write.
     */
    public function toggleIsActive(int $id): bool
    {
        $tenantId = (int) $this->findOneById($id)->tenant_id;

        $toggled = $this->bannerRepository->toggleIsActive($id);

        if ($toggled && $tenantId) {
            $this->clearBannerCache($tenantId);
        }

        return $toggled;
    }

    /**
     * Active banners for a placement on a tenant, served from cache.
     * Throws when the placement key is unknown so callers map it to a 404.
     */
    public function getActiveBanners(string $placement, int $tenantId): Collection
    {
        $case = BannerPlacement::fromKey($placement)
            ?? throw new Exception(__('banner::app.banners.invalid-placement'));

        $cacheKey = $this->cacheKey($tenantId, $case->key());

        return Cache::remember(
            $cacheKey,
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn () => $this->bannerRepository->getActiveForPlacement($tenantId, $case->value),
        );
    }

    /**
     * Invalidate cached banners for a tenant. When no placement is given,
     * every placement key is flushed — required because a write may change
     * the banner's placement column.
     */
    public function clearBannerCache(int $tenantId, ?string $placement = null): void
    {
        if ($placement !== null) {
            Cache::forget($this->cacheKey($tenantId, $placement));

            return;
        }

        foreach (BannerPlacement::keys() as $key) {
            Cache::forget($this->cacheKey($tenantId, $key));
        }
    }

    protected function cacheKey(int $tenantId, string $placementKey): string
    {
        return "banners:{$tenantId}:{$placementKey}";
    }

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     */
    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
