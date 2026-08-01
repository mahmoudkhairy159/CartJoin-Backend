<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use App\Traits\CacheTrait;
use App\Types\CacheKeysType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Repositories\ContentBlockRepository;
use Modules\Cms\App\Traits\StampsTenantContext;

/**
 * Content blocks are read on nearly every storefront render, so key lookups
 * are cached per tenant+key and invalidated on every write
 * (plan.md "Performance Goals", mirroring Banner's caching pattern).
 */
class ContentBlockService extends BaseService implements ContentBlockServiceInterface
{
    use CacheTrait;
    use StampsTenantContext;

    public const CACHE_TTL_MINUTES = 10;

    public const DEFAULT_RELATIONS = ['translations'];

    public function __construct(
        protected ContentBlockRepository $contentBlockRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->contentBlockRepository;
    }

    public function createOne(array $data): Model
    {
        $block = parent::createOne($this->stampTenantId($data));

        $this->clearContentBlockCache((int) $block->tenant_id, (string) $block->key);

        return $block;
    }

    /**
     * The record is resolved first so a missing id surfaces as "not found"
     * (→ 404) rather than the repository's generic update failure (→ 500),
     * and so the pre-write key is known for cache invalidation.
     */
    public function updateOne(array $data, int $id): bool
    {
        unset($data['tenant_id']);

        $block = $this->findOneById($id);
        $tenantId = (int) $block->tenant_id;
        $previousKey = (string) $block->key;

        $updated = parent::updateOne($data, $id);

        if ($updated) {
            // Both keys: an update may have renamed the block, and the old
            // entry would otherwise keep serving stale content until its TTL.
            $this->clearContentBlockCache($tenantId, $previousKey);
            $newKey = $data['key'] ?? $previousKey;
            $this->clearContentBlockCache($tenantId, $newKey);
        }

        return $updated;
    }

    public function deleteOne(int $id): bool
    {
        $block = $this->findOneById($id);
        $tenantId = (int) $block->tenant_id;
        $key = (string) $block->key;

        $deleted = parent::deleteOne($id);

        if ($deleted) {
            $this->clearContentBlockCache($tenantId, $key);
        }

        return $deleted;
    }

    public function toggleIsActive(int $id): bool
    {
        $block = $this->findOneById($id);

        $toggled = (bool) $block->update(['is_active' => $block->is_active ? 0 : 1]);

        if ($toggled) {
            $this->clearContentBlockCache((int) $block->tenant_id, (string) $block->key);
        }

        return $toggled;
    }

    public function findActiveByKey(int $tenantId, string $key): ?ContentBlock
    {
        $cacheKey = CacheKeysType::cmsContentBlockCacheKey($tenantId, $key);

        return $this->setCache(
            $cacheKey,
            fn () => $this->contentBlockRepository->getActiveByKey(
                $tenantId,
                $key,
                self::DEFAULT_RELATIONS,
            ),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    public function getActiveForTenant(int $tenantId): Collection
    {
        $cacheKey = CacheKeysType::cmsContentBlocksAllCacheKey($tenantId);

        return $this->setCache(
            $cacheKey,
            fn () => $this->contentBlockRepository->getActiveForTenant(
                $tenantId,
                self::DEFAULT_RELATIONS,
            ),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    /**
     * Invalidate a tenant's cached blocks. The tenant-wide "all blocks" entry
     * always goes; a specific key clears that entry too.
     *
     * With no key given, the tenant's currently-stored keys are enumerated —
     * callers that remove or rename a key must pass the pre-write key
     * explicitly, since it is by definition no longer in the database. Cache
     * stores here are not guaranteed to be taggable (tests use the array
     * store), so tag-based flushing is not an option.
     */
    public function clearContentBlockCache(int $tenantId, ?string $key = null): void
    {
        $this->deleteCache(CacheKeysType::cmsContentBlocksAllCacheKey($tenantId));

        if ($key !== null) {
            $this->deleteCache(CacheKeysType::cmsContentBlockCacheKey($tenantId, $key));

            return;
        }

        $keys = $this->contentBlockRepository
            ->getActiveForTenant($tenantId)
            ->pluck('key')
            ->all();

        $cacheKeys = array_map(
            fn (string $liveKey) => CacheKeysType::cmsContentBlockCacheKey($tenantId, $liveKey),
            $keys,
        );

        $this->deleteCaches($cacheKeys);
    }
}
