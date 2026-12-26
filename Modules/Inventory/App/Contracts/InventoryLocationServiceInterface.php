<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Inventory\App\Models\InventoryLocation;

interface InventoryLocationServiceInterface extends BaseServiceInterface
{
    /** Null means the seller cannot fulfill at any eligible location. */
    public function forOrder(int $tenantId, ?int $vendorId): ?InventoryLocation;
}
