<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\App\Models\InventoryBalance;

interface InventoryBalanceServiceInterface
{
    public function listForAdmin(array $query): LengthAwarePaginator;

    public function listForVendor(int $tenantId, int $vendorId, array $query): LengthAwarePaginator;

    public function listForTenant(int $tenantId, array $query): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $variantId): InventoryBalance;
}
