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
     *
     * The page's slugs are cleared from the storefront cache both before and
     * after the write: an update may rename a slug, and the pre-write name
     * would otherwise keep serving the old content until its TTL expired.
     */
    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id'], $data['status'], $data['published_at']);

        $this->clearPageCache($this->loadPageWithSlugs($id));

        $updated = parent::updateOne($data, $id);

        if ($updated) {
            $this->clearPageCache($this->loadPageWithSlugs($id));
        }

        return $updated;
    }

    /**
     * Delete a page, taking its cached storefront entries with it.
     */
    public function deleteOne(int $id): bool
    {
        $page = $this->loadPageWithSlugs($id);

        $deleted = parent::deleteOne($id);

        if ($deleted) {
            $this->clearPageCache($page);
        }

        return $deleted;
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
        $page = $this->loadPageWithSlugs($id);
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

        // Invalidate against the page as it stood *before* the transition: an
        // archived page is no longer discoverable through a published-only
        // query, so its cached slug entries could not be found afterwards.
        $this->clearPageCache($page);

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
     * Load a page together with its translations, so every address it is
     * cacheable under is known before a write changes or removes it.
     */
    protected function loadPageWithSlugs(int $id): CmsPage
    {
        /** @var CmsPage $page */
        $page = $this->findOneById($id, ['translations']);

        return $page;
    }

    /**
     * Invalidate the storefront cache for one page, plus the tenant's
     * published-page listing.
     *
     * Every address the page answers to is cleared — its canonical slug and
     * each per-locale translated slug — because findPublishedBySlug() caches
     * under whichever of them the guest asked for. Invalidating by
     * re-querying the tenant's *currently* published pages would miss exactly
     * the cases that matter most: a page that has just been archived,
     * moderated, renamed or deleted is by definition no longer in that set.
     */
    protected function clearPageCache(CmsPage $page): void
    {
        $tenantId = (int) $page->tenant_id;

        $this->deleteCache(CacheKeysType::cmsPublishedPagesCacheKey($tenantId));

        $slugs = collect([$page->slug])
            ->merge($page->relationLoaded('translations')
                ? $page->translations->pluck('slug')
                : $page->translations()->pluck('slug'))
            ->filter(fn ($slug) => is_string($slug) && $slug !== '')
            ->unique()
            ->map(fn (string $slug) => CacheKeysType::cmsPublishedPageSlugCacheKey($tenantId, $slug))
            ->all();

        $this->deleteCaches($slugs);
    }
}
