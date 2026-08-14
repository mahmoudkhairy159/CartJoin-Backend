<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\CommissionAdjustment;

class CommissionAdjustmentRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CommissionAdjustment::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Sum of all reversal amounts (negative) already recorded against a
     * commission — used by the cumulative cap.
     */
    public function sumReversedFor(int $tenantId, int $orderItemCommissionId): string
    {
        $sum = CommissionAdjustment::where('tenant_id', $tenantId)
            ->where('order_item_commission_id', $orderItemCommissionId)
            ->whereIn('type', [
                CommissionAdjustmentType::REFUND->value,
                CommissionAdjustmentType::RETURN->value,
            ])
            ->where('amount', '<', 0)
            ->sum('amount');

        return (string) $sum;
    }

    public function existsForRefundItem(int $refundId, int $orderItemId): bool
    {
        return CommissionAdjustment::where('refund_id', $refundId)
            ->where('order_item_id', $orderItemId)
            ->exists();
    }

    public function forSettlement(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Builder
    {
        return CommissionAdjustment::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereBetween('created_at', [$from, $to]);
    }
}
