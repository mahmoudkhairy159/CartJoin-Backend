<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\App\Models\InventoryBalance;

interface InventoryBalanceRepositoryInterface
{
    public function listForAdmin(array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function listForTenant(int $tenantId, ?array $branchIds, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function findForTenant(int $tenantId, ?array $branchIds, int $variantId): InventoryBalance;
}
