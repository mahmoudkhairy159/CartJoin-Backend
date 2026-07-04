<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Shipping\App\Models\ShippingZone;

class ShippingZoneRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ShippingZone::class;
    }

    /**
     * Shipping zones have no file uploads.
     */
    protected function fileFields(): array
    {
        return [];
    }
}
