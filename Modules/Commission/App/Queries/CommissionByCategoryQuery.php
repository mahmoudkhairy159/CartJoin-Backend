<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Commission grouped by product category (via the product hop).
 */
final class CommissionByCategoryQuery
{
    /**
     * @return list<array<string, mixed>>
     */
    public function execute(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $query = DB::table('order_item_commissions')
            ->join('order_items', 'order_items.id', '=', 'order_item_commissions.order_item_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->where('order_item_commissions.tenant_id', $tenantId)
            ->select(
                'products.category_id',
                DB::raw('COUNT(*) as commission_count'),
                DB::raw('SUM(order_item_commissions.commission_amount) as gross_commission')
            )
            ->groupBy('products.category_id');

        if ($from !== null && $to !== null) {
            $query->whereBetween('order_item_commissions.created_at', [$from, $to]);
        }

        return $query->get()->map(fn ($row): array => [
            'category_id' => $row->category_id,
            'commission_count' => (int) $row->commission_count,
            'gross_commission' => CommissionMath::normalizeScale($row->gross_commission),
        ])->all();
    }
}
