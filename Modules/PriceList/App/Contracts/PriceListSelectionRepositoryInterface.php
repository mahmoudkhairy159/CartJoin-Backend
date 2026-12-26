<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Modules\PriceList\App\DTOs\ContractBuyer;

interface PriceListSelectionRepositoryInterface
{
    public function futureQuantities(Builder $lists, array $variants, int $quantity): array;

    public function eligibleGroupIds(int $tenantId, int $userId): array;

    public function eligibleLists(
        int $tenantId,
        string $currency,
        array $groupIds,
        DateTimeInterface $evaluatedAt,
        ContractBuyer $buyer,
        string $localDate,
        ?int $previewList = null,
        ?int $previewVersion = null,
    ): Builder;

    public function latestList(Builder $lists): Builder;

    public function groupListsWithPublicFallback(Builder $lists): Builder;

    public function rankedPrices(Builder $lists, array $variants, int $quantity, bool $prioritize): Collection;
}
