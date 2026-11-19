<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Modules\FlashSale\App\DTOs\FlashSalePrice;

interface FlashSalePriceResolverInterface
{
    public function resolve(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt): ?FlashSalePrice;

    public function evaluate(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt, int $quantity, ?int $buyerId): ?FlashSalePrice;
}
