<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;

interface FlashSaleProductServiceInterface
{
    public function getProductsByFlashSale(
        int $flashSaleId,
        array $filters = [],
        array $with = [],
        int $perPage = 15
    ): LengthAwarePaginator;

    public function addProduct(FlashSale $flashSale, array $data): FlashSaleProduct;

    public function removeProduct(FlashSale $flashSale, int $variantId): bool;

    /**
     * Atomically increment sold_count on a flash sale product, enforcing stock_limit.
     * Returns true on success, false if quantity < 1 or the cap would be exceeded.
     */
    public function incrementSoldCount(int $tenantId, int $flashSaleProductId, int $quantity): bool;
}
