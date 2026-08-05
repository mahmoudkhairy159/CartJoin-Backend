<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Marketplace take rate = total commission ÷ total gross.
 */
final class MarketplaceTakeRateQuery
{
    public function execute(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $query = DB::table('order_item_commissions')->where('tenant_id', $tenantId);

        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        $totalCommission = (string) (clone $query)->sum('commission_amount');
        $totalGross = (string) (clone $query)->sum('gross_amount');

        $rate = CommissionMath::cmp($totalGross, '0') > 0
            ? bcmul(bcdiv($totalCommission, $totalGross, 6), '100', 2)
            : '0.00';

        return [
            'total_commission' => CommissionMath::normalizeScale($totalCommission),
            'total_gross' => CommissionMath::normalizeScale($totalGross),
            'take_rate' => CommissionMath::normalizeScale($rate),
        ];
    }
}
