<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

interface SellableVariantReadInterface
{
    public function isSellable(int $tenantId, int $variantId): bool;

    /**
     * @param  int[]  $variantIds
     * @return array<int, int|null> Selling vendor IDs indexed by sellable variant ID.
     */
    public function sellableVendors(int $tenantId, array $variantIds, bool $requirePositiveBasePrice = true): array;
}
