<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Support\SettlementSourceWindow;

class OrderItemCommissionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return OrderItemCommission::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function findByOrderItem(int $tenantId, int $orderItemId): ?OrderItemCommission
    {
        return OrderItemCommission::where('tenant_id', $tenantId)
            ->where('order_item_id', $orderItemId)
            ->first();
    }

    /**
     * Vendor-scoped reads — the row already carries the snapshotted vendor_id,
     * so no product hop is needed at read time (research.md R4).
     */
    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return OrderItemCommission::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId);
    }

    public function lockForReversal(int $commissionId): ?OrderItemCommission
    {
        return OrderItemCommission::where('id', $commissionId)->lockForUpdate()->first();
    }

    /**
     * Find commissions within a settlement window.
     */
    public function forSettlement(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Builder
    {
        [$from, $to] = SettlementSourceWindow::normalize($from, $to);

        return OrderItemCommission::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereRaw((Schema::hasColumn('order_item_commissions', 'available_at') ? 'COALESCE(available_at, created_at)' : 'created_at').' >= ?', [$from])
            ->whereRaw((Schema::hasColumn('order_item_commissions', 'available_at') ? 'COALESCE(available_at, created_at)' : 'created_at').' < ?', [$to]);
    }
}
