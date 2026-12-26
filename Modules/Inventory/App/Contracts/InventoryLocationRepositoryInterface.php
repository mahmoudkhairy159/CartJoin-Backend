<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Inventory\App\Models\InventoryLocation;

interface InventoryLocationRepositoryInterface extends CrudRepositoryInterface
{
    public function clearArabicName(int $id): void;

    public function hasHistory(int $tenantId, int $id): bool;

    public function findForTenant(int $tenantId, int $id): InventoryLocation;

    public function forCheckout(int $tenantId, ?int $id, ?int $vendorId = null): ?InventoryLocation;

    public function createDefaultWarehouse(int $tenantId): InventoryLocation;

    public function findForDeletion(int $id): InventoryLocation;

    public function lockTenant(int $tenantId): void;
}
