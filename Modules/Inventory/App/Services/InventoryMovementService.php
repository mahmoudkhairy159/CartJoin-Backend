<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Modules\Inventory\App\Contracts\InventoryMovementRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryMovementServiceInterface;

final readonly class InventoryMovementService implements InventoryMovementServiceInterface
{
    public function __construct(private InventoryMovementRepositoryInterface $repository) {}

    public function listForTenant(int $tenantId, array $query): LengthAwarePaginator
    {
        return $this->repository->listForTenant(
            $tenantId,
            Arr::only($query, ['type', 'variantId', 'locationId', 'dateRange', 'search']),
            ApiPagination::limit($query['perPage'] ?? null),
            (int) ($query['page'] ?? 1),
        );
    }
}
