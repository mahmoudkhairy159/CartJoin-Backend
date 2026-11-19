<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\DTOs;

readonly class FlashSalePrice
{
    public function __construct(
        public string $salePrice,
        public int $flashSaleId,
        public int $flashSaleProductId,
        public ?int $remainingQuantity = null,
        public ?int $perBuyerLimit = null,
        public bool $allowsStacking = true,
        public ?string $startsAt = null,
        public ?string $endsAt = null,
        public ?string $reason = null,
        public ?string $maximumUnitMarkdown = null,
    ) {}
}
