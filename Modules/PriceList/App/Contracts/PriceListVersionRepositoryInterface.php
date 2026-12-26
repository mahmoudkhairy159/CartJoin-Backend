<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\PriceList\App\Models\PriceList;
use Modules\PriceList\App\Models\PriceListVersion;

interface PriceListVersionRepositoryInterface
{
    public function effectiveAt(PriceList $list, DateTimeInterface $evaluatedAt): ?PriceListVersion;

    public function copyItems(PriceListVersion $target, PriceList|PriceListVersion $source, bool $copyAgreement = false): void;

    public function upsertItems(PriceListVersion $version, array $items): void;

    public function tierChanges(?PriceListVersion $previous, PriceListVersion $current): array;

    public function withHeader(PriceListVersion $version): PriceListVersion;

    public function history(PriceList $list, int $perPage): array;

    public function options(PriceList $list, ?int $versionId, int $perPage): LengthAwarePaginator;

    public function lastPublished(PriceList $list): ?PriceListVersion;

    public function lockDraft(PriceList $list): ?PriceListVersion;

    public function tierCount(PriceListVersion $version): int;

    public function hasTiers(PriceListVersion $version, bool $percentageOnly = false): bool;

    public function tiers(PriceListVersion $version, int $perPage): LengthAwarePaginator;

    public function removeTier(PriceListVersion $version, int $itemId): void;

    public function rollbackSource(PriceList $list, int $sourceVersionId): PriceListVersion;

    public function lockPublished(PriceList $list, int $versionId): PriceListVersion;

    public function previewVersion(PriceList $list, int $versionId): PriceListVersion;

    public function hasSchedule(PriceList $list, DateTimeInterface $evaluatedAt): bool;

    public function hasDraft(PriceList $list): bool;

    public function thresholds(PriceListVersion $draft, array $variantIds): Collection;

    public function conflicts(PriceList $list, DateTimeInterface $activation): bool;

    public function activeCurrency(int $currencyId): bool;

    public function persist(PriceListVersion $version): void;

    public function createVersion(PriceList $list, array $fields): PriceListVersion;

    public function minimumQuantity(PriceList|PriceListVersion $header, int $variantId, bool $requirePrice): ?int;
}
