<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Modules\FlashSale\App\DTOs\FlashSalePrice;

interface FlashSalePriceResolverInterface
{
    public function resolve(int $variantId, int $tenantId, \DateTimeInterface $evaluatedAt): ?FlashSalePrice;
}
