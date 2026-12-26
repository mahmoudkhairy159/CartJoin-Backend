<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Reports\App\Contracts\BranchOperationsRepositoryInterface;
use Modules\Tenant\App\Models\TenantBranch;

final class BranchOperationsRepository extends CustomBaseRepository implements BranchOperationsRepositoryInterface
{
    public function model(): string
    {
        return TenantBranch::class;
    }

    public function operations(int $tenantId, ?array $allowed, ?int $branchId, int $perPage): LengthAwarePaginator
    {
        $branches = TenantBranch::query()->where('tenant_id', $tenantId)
            ->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed))
            ->when($branchId !== null, fn ($query) => $query->whereKey($branchId));
        abort_if($branchId !== null && ! (clone $branches)->exists(), 404);
        $page = $branches->with('translations')->orderBy('id')->paginate(ApiPagination::limit($perPage));
        $ids = $page->getCollection()->modelKeys();

        $orders = DB::table('orders')->where('tenant_id', $tenantId)->whereIn('tenant_branch_id', $ids)
            ->selectRaw('tenant_branch_id, status, COUNT(*) AS total')->groupBy('tenant_branch_id', 'status')->get()->groupBy('tenant_branch_id');
        $stock = DB::table('inventory_locations as location')->join('inventory_balances as balance', function ($join): void {
            $join->on('balance.location_id', '=', 'location.id')->on('balance.tenant_id', '=', 'location.tenant_id');
        })->where('location.tenant_id', $tenantId)->whereIn('location.tenant_branch_id', $ids)
            ->selectRaw('location.tenant_branch_id, SUM(balance.on_hand) AS on_hand, SUM(balance.reserved) AS reserved')
            ->groupBy('location.tenant_branch_id')->get()->keyBy('tenant_branch_id');

        return $page->through(function (TenantBranch $branch) use ($orders, $stock): array {
            $quantities = $stock->get($branch->id);

            return ['branch_id' => $branch->id, 'name' => $branch->name, 'status' => $branch->status->value,
                'status_label' => $branch->status->label(), 'orders_by_status' => $orders->get($branch->id, collect())
                    ->mapWithKeys(fn ($order) => [(int) $order->status => (int) $order->total]),
                'stock' => ['on_hand' => (int) ($quantities?->on_hand ?? 0), 'reserved' => (int) ($quantities?->reserved ?? 0)]];
        });
    }
}
