<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\Shipment;

class ShipmentRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Shipment::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
