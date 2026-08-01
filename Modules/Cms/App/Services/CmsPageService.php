<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use App\Traits\CacheTrait;
use App\Types\CacheKeysType;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Repositories\CmsPageRepository;
use Modules\Cms\App\Traits\StampsTenantContext;

class CmsPageService extends BaseService implements CmsPageServiceInterface
{
    use CacheTrait;
    use StampsTenantContext;

    /** Relations every read of a page needs to serialise it. */
    public const DEFAULT_RELATIONS = ['translations', 'media'];

    /** Cache TTL for published pages on the storefront surface. */
    public const CACHE_TTL_MINUTES = 10;

    public function __construct(
        protected CmsPageRepository $cmsPageRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->cmsPageRepository;
    }

    /**
     * Create a page for the authenticated tenant.
     *
     * New pages always start as `draft` — publishing is an explicit,
     * separately-permissioned transition, so a page can never go live by
     * accident on create (REQ-043-001).
     */
    public function createOne(array $data): Model
    {
        $data = $this->stampTenantId($data);

        $data['status'] = CmsPageStatus::DRAFT->value;
        unset($data['published_at']);

        return parent::createOne($data);
    }

    /**
     * Update a page's content. Status is deliberately not writable here —
     * lifecycle changes go through transitionStatus() so the allowed-transition
     * rules cannot be bypassed with a plain field update.
     */
    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id'], $data['status'], $data['published_at']);

        return parent::updateOne($data, $id);
    }

    /**
     * Apply a lifecycle transition (REQ-043-001).
     *
     * @param  bool  $force  Platform moderation bypasses the transition map
     *                       (REQ-043-005) — a tenant never can.
     *
     * @throws Exception When the page is missing, or the transition is illegal.
     */
    public function transitionStatus(int $id, CmsPageStatus $status, bool $force = false): bool
    {
        $page = $this->findOneById($id);
        $current = $page->status;

        if ($current === $status) {
            // Already in the requested state — treat as a no-op success rather
            // than an error, so repeated publishes are idempotent.
            return true;
        }

        if (! $force && ! $current->canTransitionTo($status)) {
            throw new Exception(__('cms::app.cms-pages.invalid-transition', [
                'from' => $current->value,
                'to' => $status->value,
            ]));
        }

        $result = $this->cmsPageRepository->applyStatus($id, $status);

        // Invalidate storefront caches for this tenant's published pages.
        $this->clearPublishedPageCache((int) $page->tenant_id);

        return $result;
    }

    /**
     * Platform moderation: force any page to `archived` regardless of its
     * current state, so it leaves the public surface immediately
     * (REQ-043-005).
     */
    public function moderateArchive(int $id): bool
    {
        return $this->transitionStatus($id, CmsPageStatus::ARCHIVED, force: true);
    }

    public function findPublishedBySlug(int $tenantId, string $slug): ?CmsPage
    {
        $cacheKey = CacheKeysType::cmsPublishedPageSlugCacheKey($tenantId, $slug);

        return $this->setCache(
            $cacheKey,
            fn () => $this->cmsPageRepository->getPublishedBySlug(
                $tenantId,
                $slug,
                self::DEFAULT_RELATIONS,
            ),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    public function getPublishedForTenant(int $tenantId): Collection
    {
        $cacheKey = CacheKeysType::cmsPublishedPagesCacheKey($tenantId);

        return $this->setCache(
            $cacheKey,
            fn () => $this->cmsPageRepository->getPublishedForTenant(
                $tenantId,
                self::DEFAULT_RELATIONS,
            ),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    /**
     * Invalidate all published page caches for a tenant.
     */
    protected function clearPublishedPageCache(int $tenantId): void
    {
        $this->deleteCache(CacheKeysType::cmsPublishedPagesCacheKey($tenantId));

        // Enumerate published slugs and clear each individual slug cache.
        $publishedSlugs = $this->cmsPageRepository->getPublishedForTenant($tenantId, [])
            ->pluck('slug')
            ->all();

        $cacheKeys = array_map(
            fn (string $slug) => CacheKeysType::cmsPublishedPageSlugCacheKey($tenantId, $slug),
            $publishedSlugs,
        );

        $this->deleteCaches($cacheKeys);
    }
}
