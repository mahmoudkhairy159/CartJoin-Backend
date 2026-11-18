<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

interface CheckoutStockReadRepositoryInterface
{
    public function available(int $tenantId, int $variantId, int $quantity): bool;
}
