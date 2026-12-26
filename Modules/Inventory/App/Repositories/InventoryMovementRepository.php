<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryMovementRepositoryInterface;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\Models\InventoryReservation;

final class InventoryMovementRepository extends CustomBaseRepository implements InventoryMovementRepositoryInterface
{
    public function model(): string
    {
        return InventoryMovement::class;
    }

    public function listForTenant(int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return InventoryMovement::query()->where('inventory_movements.tenant_id', $tenantId)
            ->filter($filters)->orderByDesc('created_at')->orderByDesc('id')
            ->with(['variant.product.translations', 'location.translations'])
            ->paginate($perPage, page: $page);
    }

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
    ): InventoryMovement {
        return $this->requireStored(InventoryMovement::create([
            'tenant_id' => $stock->tenant_id,
            'variant_id' => $stock->variant_id,
            'location_id' => $stock->location_id,
            'type' => $type,
            'quantity' => $type->sign($quantity),
            'reason' => $reason,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'created_by_type' => $createdByType,
            'created_by_id' => $createdById,
        ]));
    }
}
