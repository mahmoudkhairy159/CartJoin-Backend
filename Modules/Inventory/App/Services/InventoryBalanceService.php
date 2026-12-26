<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Modules\Inventory\App\Contracts\InventoryBalanceRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryBalanceServiceInterface;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;

final readonly class InventoryBalanceService implements InventoryBalanceServiceInterface
{
    public function __construct(
        private InventoryBalanceRepositoryInterface $repository,
        private BranchStaffAccessInterface $access,
    ) {}

    public function listForAdmin(array $query): LengthAwarePaginator
    {
        return $this->repository->listForAdmin(
            Arr::only($query, ['search', 'tenantId', 'variantId', 'locationId', 'lowStock', 'vendorId', 'productId']),
            ApiPagination::limit($query['perPage'] ?? null),
            (int) ($query['page'] ?? 1),
        );
    }

    public function listForVendor(int $tenantId, int $vendorId, array $query): LengthAwarePaginator
    {
        return $this->repository->listForVendor(
            $tenantId, $vendorId,
            Arr::only($query, ['search', 'variantId', 'locationId', 'lowStock', 'productId', 'dateRange']),
            ApiPagination::limit($query['per_page'] ?? $query['perPage'] ?? null),
            (int) ($query['page'] ?? 1),
        );
    }

    public function listForTenant(int $tenantId, array $query): LengthAwarePaginator
    {
        return $this->repository->listForTenant(
            $tenantId,
            $this->access->currentBranchIds($tenantId),
            Arr::only($query, ['search', 'variantId', 'locationId', 'lowStock']),
            ApiPagination::limit($query['perPage'] ?? null),
            (int) ($query['page'] ?? 1),
        );
    }

    public function findForTenant(int $tenantId, int $variantId): InventoryBalance
    {
        return $this->repository->findForTenant($tenantId, $this->access->currentBranchIds($tenantId), $variantId);
    }
}
