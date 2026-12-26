<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface InventoryMovementRepositoryInterface
{
    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;
}
