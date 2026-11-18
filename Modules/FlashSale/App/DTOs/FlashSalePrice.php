<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\DTOs;

readonly class FlashSalePrice
{
    public function __construct(
        public string $salePrice,
        public int $flashSaleId,
        public int $flashSaleProductId,
    ) {}
}
