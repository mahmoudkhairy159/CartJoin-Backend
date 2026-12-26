<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface InventoryMovementServiceInterface
{
    public function listForTenant(int $tenantId, array $query): LengthAwarePaginator;
}
