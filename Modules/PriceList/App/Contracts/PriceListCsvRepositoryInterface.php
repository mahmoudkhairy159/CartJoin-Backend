<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Support\Collection;
use Modules\PriceList\App\Enums\PriceListCsvKind;
use Modules\PriceList\App\Models\PriceListCsvRun;

interface PriceListCsvRepositoryInterface
{
    public function createRun(array $data): PriceListCsvRun;

    public function forActor(int $tenantId, int $actorId, int $listId, string $runId, PriceListCsvKind $kind, bool $lock): PriceListCsvRun;

    public function variantsForSkus(int $tenantId, array $skus): Collection;

    public function exportRows(int $tenantId, int $listId, int $draftId, int $limit): Collection;

    public function lockRun(int $tenantId, string $runId, bool $requireCurrent = false): ?PriceListCsvRun;

    public function persist(PriceListCsvRun $run, array $changes = []): void;
}
