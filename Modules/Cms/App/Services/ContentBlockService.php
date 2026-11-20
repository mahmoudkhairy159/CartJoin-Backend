<?php

declare(strict_types=1);

namespace Modules\Cms\App\Services;

use App\Traits\CacheTrait;
use App\Types\CacheKeysType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Enums\ContentBlockType;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\ContentBlockPlacement;
use Modules\Cms\App\Models\ContentBlockRevision;
use Modules\Cms\App\Repositories\ContentBlockRepository;
use Modules\Cms\App\Support\CmsContent;
use Modules\Cms\App\Support\CmsPublication;
use Modules\Cms\App\Support\ContentBlockPresentation;
use Modules\Cms\App\Traits\StampsTenantContext;
use Modules\Product\App\Models\Product;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ContentBlockService extends BaseService implements ContentBlockServiceInterface
{
    use CacheTrait;
    use StampsTenantContext;

    public const DEFAULT_RELATIONS = ['translations', 'publishedRevision'];

    private const CACHE_TTL_MINUTES = 10;

    public function __construct(
        protected ContentBlockRepository $contentBlockRepository,
        private CmsPublication $publication,
        private ContentBlockPresentation $presentation,
        private CmsContent $content,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->contentBlockRepository;
    }

    public function createOne(array $data): Model
    {
        $data = $this->stampTenantId($data);
        $type = ContentBlockType::from((int) ($data['type'] ?? ContentBlockType::HTML->value));

        return DB::transaction(function () use ($data, $type): ContentBlock {
            $block = parent::createOne($this->normalizeContent($data, $type, (int) $data['tenant_id']))->refresh();
            $revision = $this->recordRevision($block);
            if ($block->is_active) {
                $this->assertPublishable($block);
                $this->markPublished($block, $revision);
            }
            $this->publication->changed($block, 'block.created', ['revision' => $block->revision]);

            return $block;
        }, attempts: 3);
    }

    public function updateOne(array $data, int $id): bool
    {
        $expectedRevision = $data['revision'] ?? null;
        unset($data['tenant_id'], $data['revision']);

        return DB::transaction(function () use ($data, $expectedRevision, $id): bool {
            $block = $this->contentBlockRepository->lockOne($id);
            $wasActive = (bool) $block->is_active;
            if (($data['key'] ?? $block->key) !== $block->key) {
                $this->publication->assertNotHeld($block);
            }
            if ($expectedRevision !== null) {
                $this->assertRevision($block, (int) $expectedRevision);
                if (array_keys($data) === ['is_active'] && (int) $data['is_active'] === 0) {
                    $this->unpublishLocked($block);

                    return true;
                }
                if ($block->is_active && ($data['key'] ?? $block->key) !== $block->key) {
                    throw ValidationException::withMessages(['key' => __('cms::app.publication.published-block-key')]);
                }
                $this->preserveLegacyPublication($block);
                // Only the publish command can expose a new working revision.
                if ((int) ($data['is_active'] ?? 1) === 1) {
                    unset($data['is_active']);
                }
            } elseif ((int) ($data['is_active'] ?? $block->is_active) === 1) {
                $this->publication->assertNotHeld($block);
            }

            $type = ContentBlockType::from((int) ($data['type'] ?? $block->type->value));
            $block->fill($this->normalizeContent($data, $type, (int) $block->tenant_id))->save();
            $revision = $this->recordRevision($block);
            if ($expectedRevision === null && $block->is_active) {
                $this->assertPublishable($block);
                $this->markPublished($block, $revision);
            }
            $this->publication->changed(
                $block,
                'block.updated',
                ['revision' => $block->revision],
                invalidate: $wasActive !== (bool) $block->is_active || ($expectedRevision === null && $wasActive),
            );

            return true;
        }, attempts: 3);
    }

    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $block = $this->contentBlockRepository->lockOne($id);
            $this->publication->assertNotHeld($block);
            ContentBlockPlacement::query()->where('tenant_id', $block->tenant_id)->where('content_block_id', $id)->delete();
            $this->contentBlockRepository->revisionsForBlock($block)->delete();
            $deleted = parent::deleteOne($id);
            if ($deleted) {
                $this->publication->changed($block, 'block.deleted');
            }

            return $deleted;
        }, attempts: 3);
    }

    public function toggleIsActive(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $block = $this->contentBlockRepository->lockOne($id);
            if ($block->is_active) {
                $this->unpublishLocked($block);
            } else {
                $this->publishLocked($block);
            }

            return true;
        }, attempts: 3);
    }

    public function publish(int $id, int $expectedRevision): void
    {
        DB::transaction(function () use ($id, $expectedRevision): void {
            $block = $this->contentBlockRepository->lockOne($id);
            $this->assertRevision($block, $expectedRevision);
            $this->publishLocked($block);
        }, attempts: 3);
    }

    public function revisions(int $id): array
    {
        $block = $this->findOneById($id);

        return $this->contentBlockRepository->revisionsForBlock($block)
            ->latest('revision')->limit(50)->get(['id', 'revision', 'payload', 'created_at', 'published_at'])->all();
    }

    public function restoreRevision(int $id, int $revisionId, int $expectedRevision): void
    {
        DB::transaction(function () use ($id, $revisionId, $expectedRevision): void {
            $block = $this->contentBlockRepository->lockOne($id);
            $this->assertRevision($block, $expectedRevision);
            $this->preserveLegacyPublication($block);
            $restored = $this->contentBlockRepository->revisionsForBlock($block)->findOrFail($revisionId);
            $attributes = [
                'type' => $restored->payload['type'],
                'image_url' => $restored->payload['image_url'] ?? null,
                'link_url' => $restored->payload['link_url'] ?? null,
                'product_ids' => $restored->payload['product_ids'] ?? null,
            ];
            foreach (['en', 'ar'] as $locale) {
                $attributes[$locale] = array_replace(
                    ['content' => null, 'title' => null, 'body' => null, 'image_alt' => null, 'cta_label' => null],
                    $restored->payload['translations'][$locale] ?? [],
                );
            }
            // Restoring an older version may reference a product since deleted.
            // The public catalog lookup hides any such reference.
            $block->fill($this->normalizeContent($attributes, ContentBlockType::from($attributes['type']), null))->save();
            $this->recordRevision($block);
            $this->publication->changed($block, 'block.restored', ['from_revision' => $restored->revision], invalidate: false);
        }, attempts: 3);
    }

    public function findActiveByKey(int $tenantId, string $key): ?ContentBlock
    {
        return $this->setCache(
            $this->publicKey(CacheKeysType::cmsContentBlockCacheKey($tenantId, $key), $tenantId),
            fn () => $this->contentBlockRepository->getActiveByKey($tenantId, $key, self::DEFAULT_RELATIONS),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    public function getActiveForTenant(int $tenantId): Collection
    {
        return $this->setCache(
            $this->publicKey(CacheKeysType::cmsContentBlocksAllCacheKey($tenantId), $tenantId),
            fn () => $this->contentBlockRepository->getActiveForTenant($tenantId, self::DEFAULT_RELATIONS),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    public function clearContentBlockCache(int $tenantId, ?string $key = null): void
    {
        $this->deleteCache($this->publicKey(CacheKeysType::cmsContentBlocksAllCacheKey($tenantId), $tenantId));
        $keys = $key === null ? $this->contentBlockRepository->getActiveForTenant($tenantId)->pluck('key') : collect([$key]);
        foreach ($keys as $value) {
            $this->deleteCache($this->publicKey(CacheKeysType::cmsContentBlockCacheKey($tenantId, $value), $tenantId));
        }
    }

    public function activePayloads(int $tenantId, int $limit = 100): array
    {
        $records = $this->getActiveForTenant($tenantId)->take($limit)
            ->map(fn (ContentBlock $block): array => [$block, null])->all();

        return $this->presentation->publicPayloads($tenantId, $records);
    }

    public function validatePlacements(int $tenantId, array $placements): void
    {
        $ids = $this->placementIds($placements);
        if ($ids !== [] && (count($ids) !== count(array_unique($ids))
            || $this->contentBlockRepository->blocksForPlacements($tenantId, $ids, true)->count() !== count($ids))) {
            throw ValidationException::withMessages(['blocks' => __('cms::app.publication.invalid-blocks')]);
        }
    }

    public function snapshotPlacements(int $tenantId, array $placements, bool $preview = false): array
    {
        $ids = $this->placementIds($placements);
        if ($ids === []) {
            return [];
        }

        $blocks = $this->contentBlockRepository->blocksForPlacements($tenantId, $ids, $preview, lock: true);
        if ($blocks->count() !== count($ids)) {
            throw ValidationException::withMessages(['blocks' => __('cms::app.publication.unpublished-blocks')]);
        }

        $pinned = $this->pinnedRevisions($tenantId, $placements, $preview);

        return collect($placements)->values()->map(function (array $placement, int $index) use ($blocks, $pinned, $preview): array {
            $block = $blocks->get((int) $placement['block_id']);
            $this->preserveLegacyPublication($block);
            $revision = $pinned->get($placement['revision_id'] ?? null);
            if ((int) $revision?->content_block_id !== $block->id) {
                $revision = $preview ? $this->workingRevision($block) : null;
            }

            return [
                'block_id' => $block->id,
                'revision_id' => $revision?->id ?? $block->published_revision_id,
                'sort_order' => $placement['sort_order'] ?? $index,
            ];
        })->all();
    }

    public function resolvePlacements(int $tenantId, array $placements, bool $preview = false): array
    {
        $ids = $this->placementIds($placements);
        if ($ids === []) {
            return [];
        }

        $blocks = $this->contentBlockRepository->blocksForPlacements($tenantId, $ids, $preview);
        $revisions = $this->pinnedRevisions($tenantId, $placements, $preview);

        $records = collect($placements)->sortBy('sort_order')
            ->map(function (array $placement) use ($blocks, $revisions, $preview): ?array {
                $block = $blocks->get((int) $placement['block_id']);
                if ($block === null) {
                    return null;
                }
                $revisionId = $placement['revision_id'] ?? null;
                $revision = $revisions->get($revisionId);
                if ($revisionId !== null && (int) $revision?->content_block_id !== $block->id) {
                    return null;
                }

                return [$block, $revision?->payload ?? ($preview ? $this->presentation->snapshot($block) : null)];
            })->filter()->values()->all();

        return $this->presentation->publicPayloads($tenantId, $records);
    }

    private function pinnedRevisions(int $tenantId, array $placements, bool $preview): Collection
    {
        $ids = array_values(array_filter(array_column($placements, 'revision_id')));

        return $ids === [] ? collect() : ContentBlockRevision::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($ids)
            ->when(! $preview, fn ($query) => $query->whereNotNull('published_at'))
            ->get()
            ->keyBy('id');
    }

    public function journalPlacements(int $tenantId): array
    {
        return $this->contentBlockRepository->journalPlacements($tenantId)->limit(12)->get()
            ->map(fn (ContentBlockPlacement $placement): array => [
                'block_id' => $placement->content_block_id,
                'sort_order' => $placement->sort_order,
            ])->all();
    }

    public function setJournalPlacements(int $tenantId, array $placements): void
    {
        DB::transaction(function () use ($tenantId, $placements): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $this->validatePlacements($tenantId, $placements);
            $query = $this->contentBlockRepository->journalPlacements($tenantId)->reorder();
            $subject = (clone $query)->first();
            $query->delete();
            foreach (array_values($placements) as $index => $placement) {
                $created = ContentBlockPlacement::create([
                    'tenant_id' => $tenantId,
                    'content_block_id' => $placement['block_id'],
                    'location' => 'journal',
                    'sort_order' => $placement['sort_order'] ?? $index,
                ]);
                $subject ??= $created;
            }
            if ($subject !== null) {
                $this->publication->changed($subject, 'journal.placements-updated', ['block_ids' => $this->placementIds($placements)]);
            }
        }, attempts: 3);
    }

    public function moderate(int $id, ?string $reason = null): void
    {
        $this->publication->hold($this->findOneById($id), $reason);
    }

    public function release(int $id, ?string $reason = null): void
    {
        $this->publication->release($this->findOneById($id), $reason);
    }

    private function publishLocked(ContentBlock $block): void
    {
        $this->publication->assertNotHeld($block);
        $this->assertPublishable($block);
        $revision = $this->workingRevision($block);
        $this->markPublished($block, $revision);
        $this->publication->changed($block, 'block.published', ['revision' => $block->revision]);
    }

    private function unpublishLocked(ContentBlock $block): void
    {
        if ($block->is_active) {
            $block->update(['is_active' => 0]);
            $this->publication->changed($block, 'block.unpublished', ['revision' => $block->revision]);
        }
    }

    private function preserveLegacyPublication(ContentBlock $block): void
    {
        if ($block->is_active && $block->published_revision_id === null) {
            $this->markPublished($block, $this->workingRevision($block));
        }
    }

    private function markPublished(ContentBlock $block, ContentBlockRevision $revision): void
    {
        if ($revision->published_at === null) {
            $revision->forceFill(['published_at' => now()])->save();
        }
        $block->forceFill(['is_active' => 1, 'published_revision_id' => $revision->id])->save();
    }

    private function workingRevision(ContentBlock $block): ContentBlockRevision
    {
        return $this->contentBlockRepository->revisionsForBlock($block)->where('revision', $block->revision)->first()
            ?? $this->recordRevision($block);
    }

    private function recordRevision(ContentBlock $block): ContentBlockRevision
    {
        $revision = (int) $block->revision + 1;
        $block->forceFill(['revision' => $revision])->save();
        $block->load('translations');

        return ContentBlockRevision::create([
            'tenant_id' => $block->tenant_id,
            'content_block_id' => $block->id,
            'revision' => $revision,
            'payload' => $this->presentation->snapshot($block),
        ]);
    }

    private function normalizeContent(array $data, ContentBlockType $type, ?int $tenantId): array
    {
        foreach (['en', 'ar'] as $locale) {
            foreach (['content', 'body'] as $field) {
                if ($type === ContentBlockType::HTML && array_key_exists($field, $data[$locale] ?? [])) {
                    $data[$locale][$field] = $this->content->html($data[$locale][$field], httpsImages: true);
                }
            }
        }
        foreach (['image_url', 'link_url'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $url = $field === 'image_url' ? $this->content->imageUrl($data[$field]) : $this->content->url($data[$field]);
            if ($data[$field] !== null && $url === null) {
                throw ValidationException::withMessages([$field => __($field === 'image_url'
                    ? 'cms::app.publication.invalid-image-url'
                    : 'cms::app.publication.invalid-url')]);
            }
            $data[$field] = $url;
        }
        if (isset($data['product_ids'])) {
            $data['product_ids'] = array_map('intval', $data['product_ids']);
            if ($tenantId !== null && $data['product_ids'] !== [] && Product::query()->where('tenant_id', $tenantId)
                ->whereKey($data['product_ids'])->count() !== count($data['product_ids'])) {
                throw ValidationException::withMessages(['product_ids' => __('cms::app.publication.invalid-products')]);
            }
        }

        return $data;
    }

    private function assertPublishable(ContentBlock $block): void
    {
        if ($block->type === ContentBlockType::PRODUCT_LIST && empty($block->product_ids)) {
            throw ValidationException::withMessages(['product_ids' => __('cms::app.publication.block-products-required')]);
        }
        if ($block->type !== ContentBlockType::IMAGE_CTA) {
            return;
        }
        $errors = [];
        foreach (['image_url', 'link_url'] as $field) {
            if ($this->content->url($block->{$field}) === null) {
                $errors[$field] = __('validation.required', ['attribute' => $field]);
            }
        }
        $translations = $block->getTranslationsArray();
        foreach (['cta_label', 'image_alt'] as $field) {
            if (empty($translations['en'][$field]) && empty($translations['ar'][$field])) {
                $errors['en.'.$field] = __('validation.required', ['attribute' => $field]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertRevision(ContentBlock $block, int $expected): void
    {
        if ((int) $block->revision !== $expected) {
            throw new ConflictHttpException(__('cms::app.publication.revision-conflict'));
        }
    }

    private function placementIds(array $placements): array
    {
        return array_map('intval', array_column($placements, 'block_id'));
    }

    private function publicKey(string $key, int $tenantId): string
    {
        return $key.'-cms-'.$this->publication->generation($tenantId);
    }
}
