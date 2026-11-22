<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\App\Models\InventoryTransferRequest;

interface InventoryTransferServiceInterface
{
    public function move(int $tenantId, array $input, Model $actor): InventoryTransferRequest;
}
