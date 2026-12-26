<?php

declare(strict_types=1);

namespace Modules\Cms\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cms\App\Contracts\ContentBlockRepositoryInterface;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\ContentBlockPlacement;
use Modules\Cms\App\Models\ContentBlockRevision;
use Modules\Product\App\Models\Product;

class ContentBlockRepository extends CustomBaseRepository implements ContentBlockRepositoryInterface
{
    public function model(): string
    {
        return ContentBlock::class;
    }

    /** Content blocks hold text, never uploads. */
    public function fileFields(): array
    {
        return [];
    }

    /**
     * An active content block of a tenant, addressed by its machine key
     * (REQ-043-002). Returns null for unknown/inactive keys so the caller
     * can answer 404.
     */
    public function getActiveByKey(int $tenantId, string $key, array $with = []): ?ContentBlock
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('key', $key)
            ->where('is_active', 1)
            ->whereNull('moderation_held_at')
            ->with($with)
            ->first();
    }

    /**
     * Every active block of a tenant — lets a storefront hydrate all its
     * blocks in one request instead of one call per key.
     */
    public function getActiveForTenant(int $tenantId, array $with = []): Collection
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('is_active', 1)
            ->whereNull('moderation_held_at')
            ->orderBy('key')
            ->with($with)
            ->limit(100)
            ->get();
    }

    public function lockOne(int $id): ContentBlock
    {
        return $this->applyTenantPredicate($this->model->newQuery())->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function blocksForPlacements(int $tenantId, array $ids, bool $preview, bool $lock = false): Collection
    {
        return $this->model->withoutActiveScope()
            ->where('tenant_id', $tenantId)
            ->whereKey($ids)
            ->when(! $preview, fn ($query) => $query->where('is_active', 1)->whereNull('moderation_held_at'))
            ->with(['translations', 'publishedRevision'])
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()->keyBy('id');
    }

    public function revisionsForBlock(ContentBlock $block): Builder
    {
        return ContentBlockRevision::query()
            ->where('tenant_id', $block->tenant_id)
            ->where('content_block_id', $block->id);
    }

    public function journalPlacements(int $tenantId): Builder
    {
        return ContentBlockPlacement::query()
            ->where('tenant_id', $tenantId)
            ->where('location', 'journal')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Whether a key is already used within a tenant (keys are unique per
     * tenant, never globally).
     */
    public function keyExistsForTenant(int $tenantId, string $key, ?int $ignoreId = null): bool
    {
        return $this->model
            ->newQuery()
            ->where('tenant_id', $tenantId)
            ->where('key', $key)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function countForExport(array $filters = []): int
    {
        return $this->model->newQuery()->filter($filters)->count();
    }

    public function persist(ContentBlock|ContentBlockRevision|ContentBlockPlacement $record): void
    {
        if (! $record->save()) {
            throw new \RuntimeException('Required record was not persisted.');
        }
    }

    public function pinnedRevisions(int $tenantId, array $placements, bool $preview): \Illuminate\Support\Collection
    {
        $ids = array_values(array_filter(array_column($placements, 'revision_id')));

        return $ids === [] ? collect() : ContentBlockRevision::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($ids)
            ->when(! $preview, fn ($query) => $query->whereNotNull('published_at'))
            ->get()
            ->keyBy('id');
    }

    public function replacePlacements(int $tenantId, array $placements): ?ContentBlockPlacement
    {
        $query = $this->journalPlacements($tenantId)->reorder();
        $subject = (clone $query)->first();
        $query->delete();
        foreach (array_values($placements) as $index => $placement) {
            $created = new ContentBlockPlacement([
                'tenant_id' => $tenantId,
                'content_block_id' => $placement['block_id'],
                'location' => 'journal',
                'sort_order' => $placement['sort_order'] ?? $index,
            ]);
            $this->persist($created);
            $subject ??= $created;
        }

        return $subject;
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function clearPlacements(ContentBlock $block): void
    {
        ContentBlockPlacement::query()->where('tenant_id', $block->tenant_id)->where('content_block_id', $block->id)->delete();
    }

    public function countProducts(int $tenantId, array $ids): int
    {
        return Product::query()->where('tenant_id', $tenantId)->whereKey($ids)->count();
    }

    public function createRevision(array $attributes): ContentBlockRevision
    {
        $revision = new ContentBlockRevision($attributes);
        $this->persist($revision);

        return $revision;
    }
}
