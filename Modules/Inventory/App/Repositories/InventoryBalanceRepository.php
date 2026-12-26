<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryBalanceRepositoryInterface;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Repositories\Concerns\ScopesVendorInventory;

final class InventoryBalanceRepository extends CustomBaseRepository implements InventoryBalanceRepositoryInterface
{
    use ScopesVendorInventory;

    public function model(): string
    {
        return InventoryBalance::class;
    }

    public function listForAdmin(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return InventoryBalance::query()->filter($filters)
            ->with(['variant.product.translations', 'location.translations'])
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return InventoryBalance::query()->where('inventory_balances.tenant_id', $tenantId)
            ->whereIn('variant_id', $this->vendorVariants($tenantId, $vendorId)->select('product_variants.id'))
            ->filter($filters)
            ->with(['variant.translations', 'variant.product.translations', 'location.translations'])
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function listForTenant(int $tenantId, ?array $branchIds, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->tenantBalances($tenantId, $branchIds)->filter($filters)
            ->orderBy('id')->paginate($perPage, page: $page);
    }

    public function findForTenant(int $tenantId, ?array $branchIds, int $variantId): InventoryBalance
    {
        return $this->tenantBalances($tenantId, $branchIds)->where('variant_id', $variantId)->firstOrFail();
    }

    private function tenantBalances(int $tenantId, ?array $branchIds): Builder
    {
        // An empty assignment list grants no branches. Only null means unrestricted.
        return InventoryBalance::query()->where('inventory_balances.tenant_id', $tenantId)
            ->when($branchIds !== null, fn ($query) => $query->whereHas('location', fn ($location) => $location
                ->where('inventory_locations.tenant_id', $tenantId)->whereIn('tenant_branch_id', $branchIds)))
            ->with(['variant.product.translations', 'location.translations']);
    }
}
