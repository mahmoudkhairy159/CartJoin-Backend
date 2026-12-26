<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\VendorAdmin\App\Models\VendorAdmin;

interface InventoryAdjustmentServiceInterface
{
    public function listForTenant(int $tenantId, array $query): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $id): InventoryAdjustment;

    /** @return list<int|string> Original adjustment line keys for out-of-scope variants. */
    public function unavailableTenantVariantLines(int $tenantId, array $variantIds): array;

    public function storeForTenant(int $tenantId, TenantAdmin $actor, array $data): ?InventoryAdjustment;

    public function listForVendor(int $tenantId, int $vendorId, array $query): LengthAwarePaginator;

    public function storeForVendor(int $tenantId, VendorAdmin $actor, array $data): ?InventoryAdjustment;
}
