<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\FlashSale\App\Models\FlashSale;

class FlashSaleRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return FlashSale::class;
    }

    protected function fileFields(): array
    {
        return ['image' => 'image'];
    }
}
