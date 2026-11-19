<?php

declare(strict_types=1);

namespace Modules\PriceList\App\DTOs;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class PriceListItemPage
{
    public function __construct(
        public LengthAwarePaginator $items,
        public int $revision,
    ) {}
}
