<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Repositories\CommissionAdjustmentRepository;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Pure-read settlement aggregation. Computes net commission at read time:
 *
 *   SUM(order_item_commissions.commission_amount) + SUM(commission_adjustments.amount)
 *
 * Nothing denormalized, nothing cached, nothing rewritten.
 */
final class CommissionSettlementQuery
{
    public function __construct(
        private readonly OrderItemCommissionRepository $commissionRepository,
        private readonly CommissionAdjustmentRepository $adjustmentRepository,
    ) {}

    /**
     * @return array{gross_commission: string, adjustments: string, net_commission: string, commission_count: int, adjustment_count: int}
     */
    public function totals(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        $commissionSum = (string) $this->commissionRepository
            ->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)
            ->sum('commission_amount');

        $commissionCount = $this->commissionRepository
            ->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)
            ->count();

        $adjustmentSum = (string) $this->adjustmentRepository
            ->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)
            ->sum('amount');

        $adjustmentCount = $this->adjustmentRepository
            ->forSettlement($tenantId, $vendorId, $currencyId, $from, $to)
            ->count();

        $net = bcadd($commissionSum, $adjustmentSum, 2);

        return [
            'gross_commission' => CommissionMath::normalizeScale($commissionSum),
            'adjustments' => CommissionMath::normalizeScale($adjustmentSum),
            'net_commission' => CommissionMath::normalizeScale($net),
            'commission_count' => $commissionCount,
            'adjustment_count' => $adjustmentCount,
        ];
    }

    /**
     * Transition all `available` (and `pending`) commissions in the window to
     * `settled`, stamping `settled_at`. Idempotent — a settled row is skipped.
     *
     * @return int Rows transitioned.
     */
    public function markSettled(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): int
    {
        return OrderItemCommission::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('status', [CommissionStatus::PENDING->value, CommissionStatus::AVAILABLE->value])
            ->update([
                'status' => CommissionStatus::SETTLED->value,
                'settled_at' => now(),
            ]);
    }
}
