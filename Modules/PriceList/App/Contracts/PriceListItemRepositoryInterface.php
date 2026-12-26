<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Contracts;

use Illuminate\Support\Collection;
use Modules\PriceList\App\Models\PriceList;

interface PriceListItemRepositoryInterface
{
    public function hasItems(PriceList $list): bool;

    public function thresholds(PriceList $list, array $variantIds): Collection;

    public function remove(PriceList $list, int $itemId): void;
}
