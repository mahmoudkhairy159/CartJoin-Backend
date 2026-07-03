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
}
