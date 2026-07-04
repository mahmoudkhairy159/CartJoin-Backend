<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Models\InventoryLocation;

class InventoryLocationRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return InventoryLocation::class;
    }

    public function fileFields(): array
    {
        return [];
    }
}
