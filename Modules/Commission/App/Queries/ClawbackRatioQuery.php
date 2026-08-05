<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Clawback ratio = |total adjustments| ÷ total commission.
 */
final class ClawbackRatioQuery
{
    public function execute(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $commissionQuery = DB::table('order_item_commissions')->where('tenant_id', $tenantId);
        $adjustmentQuery = DB::table('commission_adjustments')->where('tenant_id', $tenantId);

        if ($from !== null && $to !== null) {
            $commissionQuery->whereBetween('created_at', [$from, $to]);
            $adjustmentQuery->whereBetween('created_at', [$from, $to]);
        }

        $totalCommission = (string) $commissionQuery->sum('commission_amount');
        $totalClawback = (string) $adjustmentQuery->sum('amount');

        $absClawback = ltrim($totalClawback, '-');
        $ratio = CommissionMath::cmp($totalCommission, '0') > 0
            ? bcmul(bcdiv($absClawback, $totalCommission, 6), '100', 2)
            : '0.00';

        return [
            'total_commission' => CommissionMath::normalizeScale($totalCommission),
            'total_clawback' => CommissionMath::normalizeScale($totalClawback),
            'clawback_ratio' => CommissionMath::normalizeScale($ratio),
        ];
    }
}
