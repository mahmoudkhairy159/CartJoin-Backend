<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cms\App\Models\ContentBlock;
use Modules\Cms\App\Models\ContentBlockPlacement;
use Modules\Cms\App\Models\ContentBlockRevision;

interface ContentBlockRepositoryInterface extends CrudRepositoryInterface
{
    public function getActiveByKey(int $tenantId, string $key, array $with = []): ?ContentBlock;

    public function getActiveForTenant(int $tenantId, array $with = []): Collection;

    public function lockOne(int $id): ContentBlock;

    public function blocksForPlacements(int $tenantId, array $ids, bool $preview, bool $lock = false): Collection;

    public function revisionsForBlock(ContentBlock $block): Builder;

    public function journalPlacements(int $tenantId): Builder;

    public function persist(ContentBlock|ContentBlockRevision|ContentBlockPlacement $record): void;

    public function pinnedRevisions(int $tenantId, array $placements, bool $preview): \Illuminate\Support\Collection;

    public function replacePlacements(int $tenantId, array $placements): ?ContentBlockPlacement;

    public function lockTenant(int $tenantId): void;

    public function clearPlacements(ContentBlock $block): void;

    public function countProducts(int $tenantId, array $ids): int;

    public function createRevision(array $attributes): ContentBlockRevision;
}
