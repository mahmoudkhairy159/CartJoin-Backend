<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Modules\Commission\App\Contracts\CommissionLedgerRepositoryInterface;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Vendor\App\Models\TenantVendor;

final class CommissionLedgerRepository implements CommissionLedgerRepositoryInterface
{
    public function commissions(CommissionLedgerScope $scope, array $filters): LengthAwarePaginator
    {
        return $this->page($this->entries($scope), $filters);
    }

    public function adjustments(CommissionLedgerScope $scope, array $filters): LengthAwarePaginator
    {
        $query = $this->scoped(CommissionAdjustment::query(), $scope);
        $relations = match (true) {
            $scope->vendorId !== null => ['currency.translations'],
            $scope->tenantId !== null => ['vendor.translations', 'order:id,order_number'],
            default => ['vendor.translations', 'currency:id,code'],
        };

        return $this->page($query->with($relations), $filters);
    }

    public function find(CommissionLedgerScope $scope, int $id): ?OrderItemCommission
    {
        $query = $this->entries($scope);
        if ($scope->tenantId !== null && $scope->vendorId === null) {
            $query->with('rule:id,type');
        }

        return $query->find($id);
    }

    public function dropdown(array $filters): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $criteria = Arr::only($filters, ['tenantId', 'vendorId', 'currencyId', 'orderId', 'orderItemId', 'status']);
        if ($search !== '') {
            $criteria['dropdownSearch'] = $search;
        }

        return OrderItemCommission::query()->with(['order:id,order_number', 'currency:id,code'])
            ->filter($criteria)->orderByDesc('id')
            ->paginate(ApiPagination::limit($filters['per_page'] ?? null, 20), page: (int) ($filters['page'] ?? 1));
    }

    private function entries(CommissionLedgerScope $scope): Builder
    {
        $query = $this->scoped(OrderItemCommission::query(), $scope);
        if ($scope->vendorId !== null) {
            $owned = static fn ($row) => $row->where('tenant_id', $scope->tenantId)
                ->where('vendor_id', $scope->vendorId);

            return $query->with(['order' => $owned, 'orderItem' => $owned, 'currency.translations']);
        }

        $relations = ['vendor.translations', 'order:id,order_number'];
        if ($scope->tenantId === null) {
            $relations[] = 'currency:id,code';
            $relations[] = 'orderItem:id,product_name,variant_name,sku';
        } else {
            $relations[] = 'orderItem:id,product_id,product_name,variant_name,sku';
        }

        return $query->with($relations);
    }

    private function scoped(Builder $query, CommissionLedgerScope $scope): Builder
    {
        if ($scope->tenantId === null) {
            return $query;
        }
        $table = $query->getModel()->getTable();
        $query->where($table.'.tenant_id', $scope->tenantId);
        if ($scope->vendorId !== null) {
            return $query->where($table.'.vendor_id', $scope->vendorId);
        }

        // The Tenant UI links to the store's association, not the global vendor ID.
        return $query->select($table.'.*')->addSelect([
            'tenant_vendor_id' => TenantVendor::query()->select('id')
                ->whereColumn('tenant_vendors.vendor_id', $table.'.vendor_id')
                ->where('tenant_vendors.tenant_id', $scope->tenantId)->limit(1),
        ]);
    }

    private function page(Builder $query, array $filters): LengthAwarePaginator
    {
        return $query->filter(Arr::except($filters, ['page', 'per_page']))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiPagination::limit($filters['per_page'] ?? null, 15), page: (int) ($filters['page'] ?? 1));
    }
}
