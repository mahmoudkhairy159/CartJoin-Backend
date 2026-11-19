<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Support\SettlementSourceWindow;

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
        [$from, $to] = SettlementSourceWindow::normalize($from, $to);
        $hasAvailability = Schema::hasColumn('order_item_commissions', 'available_at');
        $effective = $hasAvailability ? 'CASE WHEN commission_adjustments.type IN (1,2) AND original_fee.available_at > commission_adjustments.created_at THEN original_fee.available_at ELSE commission_adjustments.created_at END' : 'commission_adjustments.created_at';

        return CommissionAdjustment::query()->leftJoin('order_item_commissions as original_fee', function ($join): void {
            $join->on('original_fee.id', '=', 'commission_adjustments.order_item_commission_id')
                ->on('original_fee.tenant_id', '=', 'commission_adjustments.tenant_id')->on('original_fee.vendor_id', '=', 'commission_adjustments.vendor_id')
                ->on('original_fee.currency_id', '=', 'commission_adjustments.currency_id')->on('original_fee.order_id', '=', 'commission_adjustments.order_id')
                ->on('original_fee.order_item_id', '=', 'commission_adjustments.order_item_id');
        })->where('commission_adjustments.tenant_id', $tenantId)->where('commission_adjustments.vendor_id', $vendorId)->where('commission_adjustments.currency_id', $currencyId)
            ->whereRaw($effective.' >= ?', [$from])->whereRaw($effective.' < ?', [$to])
            ->select('commission_adjustments.*')->addSelect(['original_fee.id as original_id', 'original_fee.status as original_status', 'original_fee.settled_at as original_settled_at'])
            ->selectRaw(($hasAvailability ? 'original_fee.available_at' : 'NULL').' as original_available_at')->selectRaw($effective.' as source_effective_at');
    }
}
