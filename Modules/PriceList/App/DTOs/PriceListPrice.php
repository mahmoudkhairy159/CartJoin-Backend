<?php

declare(strict_types=1);

namespace Modules\PriceList\App\DTOs;

/**
 * A price-list override resolved for one variant in one tenant/currency/user-group
 * context. Mirrors Modules\FlashSale\App\DTOs\FlashSalePrice.
 *
 * `price` is a string, not a float: money is DECIMAL(10,2) end to end and the
 * consuming Pricing stage feeds it straight into bcmath-backed Money arithmetic.
 */
readonly class PriceListPrice
{
    public function __construct(
        public string $price,
        public int $priceListId,
    ) {}
}
