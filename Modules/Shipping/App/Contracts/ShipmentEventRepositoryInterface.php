<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Contracts;

use Modules\Shipping\App\Models\ShipmentEvent;

interface ShipmentEventRepositoryInterface
{
    public function create(array $data): ShipmentEvent;
}
