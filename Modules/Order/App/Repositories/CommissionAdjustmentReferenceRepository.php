<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\CommissionAdjustmentReferenceRepositoryInterface;
use Modules\Order\App\Models\Order;

final class CommissionAdjustmentReferenceRepository extends CustomBaseRepository implements CommissionAdjustmentReferenceRepositoryInterface
{
    public function model(): string
    {
        return Order::class;
    }

    public function matches(int $tenantId, int $vendorId, int $currencyId, ?int $orderId, ?int $orderItemId): bool
    {
        $query = DB::table('orders as o')->where('o.tenant_id', $tenantId)->where('o.vendor_id', $vendorId)->where('o.currency_id', $currencyId);
        if ($orderId !== null) {
            $query->where('o.id', $orderId);
        }
        if ($orderItemId !== null) {
            $query->join('order_items as oi', fn ($join) => $join->on('oi.order_id', '=', 'o.id')->on('oi.tenant_id', '=', 'o.tenant_id'))
                ->where('oi.id', $orderItemId)->where('oi.vendor_id', $vendorId);
        }

        // The adjustment action calls inside its write transaction; retain the
        // original ownership proof until that financial append commits.
        return $query->lockForUpdate()->first(['o.id']) !== null;
    }
}
