<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\ShippingRate;

class ShippingRateRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ShippingRate::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
