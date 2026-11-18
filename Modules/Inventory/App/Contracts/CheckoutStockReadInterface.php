<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

/** Current checkout-location eligibility only; never reserves or creates inventory. */
interface CheckoutStockReadInterface
{
    public function available(int $tenantId, int $variantId, int $quantity): bool;
}
