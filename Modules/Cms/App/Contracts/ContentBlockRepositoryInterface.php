<?php

declare(strict_types=1);

namespace Modules\Cms\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Cms\App\Models\ContentBlock;

interface ContentBlockRepositoryInterface extends CrudRepositoryInterface
{
    public function getActiveByKey(int $tenantId, string $key, array $with = []): ?ContentBlock;

    public function getActiveForTenant(int $tenantId, array $with = []): Collection;

    public function lockOne(int $id): ContentBlock;

    public function blocksForPlacements(int $tenantId, array $ids, bool $preview, bool $lock = false): Collection;

    public function revisionsForBlock(ContentBlock $block): Builder;

    public function journalPlacements(int $tenantId): Builder;
}
