<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\PriceList\App\DTOs\PriceListItemPage;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

interface PriceListVersionServiceInterface
{
    public function history(int $listId, int $perPage = 15): array;

    public function options(int $listId, int $perPage, string $search): LengthAwarePaginator;

    public function createDraft(array $data): PriceListVersion;

    public function openDraft(int $listId, ?int $expectedRevision = null): PriceListVersion;

    /** @return array{lists: int, tiers: int} */
    public function backfillLegacy(bool $apply): array;

    public function updateDraft(int $listId, int $expectedRevision, array $data): int;

    public function draftItems(int $listId, int $perPage): PriceListItemPage;

    public function upsertItems(int $listId, int $expectedRevision, array $items): int;

    public function deleteItem(int $listId, int $itemId, int $expectedRevision): int;

    public function publish(int $listId, int $expectedRevision, ?DateTimeInterface $activatesAt): PriceListVersion;

    public function rollback(int $listId, int $sourceVersionId, int $expectedRevision): PriceListVersion;

    public function cancel(int $listId, int $versionId, int $expectedRevision): PriceListVersion;

    /** Call in a transaction so the list and draft remain locked through follow-up work. */
    public function lockDraft(int $listId, ?int $expectedRevision = null): PriceListVersion;

    public function upsertImportedItems(int $listId, int $draftId, int $expectedRevision, array $items): int;

    public function versionForPreview(int $listId, ?int $versionId, DateTimeInterface $evaluatedAt): ?PriceListVersion;

    public function unpublishedStateForPreview(int $listId, DateTimeInterface $evaluatedAt): ?string;

    public function minimumQuantityForPreview(PriceList|PriceListVersion $header, int $variantId, ?int $vendorId): ?int;
}
