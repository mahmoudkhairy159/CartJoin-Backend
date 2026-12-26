<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\Models\InventoryLocation;

interface InventoryAdjustmentRepositoryInterface
{
    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $id): InventoryAdjustment;

    public function tenantVariantIds(int $tenantId, array $variantIds): array;

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    public function lockVariants(int $tenantId, ?int $vendorId, array $variantIds): bool;

    public function stockLocationForVendor(int $tenantId, int $vendorId): InventoryLocation;

    public function createWithItems(array $attributes, array $items): InventoryAdjustment;

    public function appliedForVendor(int $tenantId, int $vendorId, int $id): InventoryAdjustment;

    public function lockWithItems(int $tenantId, int $id): InventoryAdjustment;

    public function recordQuantities(InventoryAdjustmentItem $item, int $before, int $after): void;

    public function markApplied(InventoryAdjustment $adjustment): void;
}
