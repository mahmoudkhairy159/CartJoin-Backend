<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\Models\InventoryReservation;

interface InventoryMovementRepositoryInterface
{
    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator;

    /** Quantity is a magnitude. The movement type determines the ledger sign. */
    public function record(
        InventoryBalance|InventoryReservation $stock,
        InventoryMovementType $type,
        int $quantity,
        ?string $reason,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $createdByType = null,
        ?int $createdById = null,
    ): InventoryMovement;
}
