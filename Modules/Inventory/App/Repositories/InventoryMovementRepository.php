<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryMovementRepositoryInterface;
use Modules\Inventory\App\Models\InventoryMovement;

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
}
