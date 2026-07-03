<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Models\FlashSaleProduct;

class FlashSaleProductRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return FlashSaleProduct::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
