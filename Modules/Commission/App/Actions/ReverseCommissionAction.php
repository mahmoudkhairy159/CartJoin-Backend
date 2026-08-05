<?php

declare(strict_types=1);

namespace Modules\Commission\App\Actions;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\DTOs\ReversalPlan;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Events\CommissionReversed;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Repositories\CommissionAdjustmentRepository;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Refund\App\Models\Refund;

/**
 * Proportional, append-only reversal of commission for a refund.
 *
 *   reversal = original.commission_amount × (refunded_line_gross ÷ original.gross_amount)
 *
 * Capped at `commission_amount − already_reversed`, under a row lock so
 * concurrent reversals cannot jointly over-reverse. Never edits the original
 * commission's money columns.
 */
final class ReverseCommissionAction
{
    public function __construct(
        private readonly OrderItemCommissionRepository $commissionRepository,
        private readonly CommissionAdjustmentRepository $adjustmentRepository,
    ) {}

    public function execute(Refund $refund): array
    {
        $adjustments = [];
        $tenantId = (int) $refund->tenant_id;

        foreach ($refund->items as $refundItem) {
            $commission = $this->commissionRepository->findByOrderItem($tenantId, (int) $refundItem->order_item_id);

            if ($commission === null) {
                Log::info('Commission reversal skipped — no commission for order item.', [
                    'refund_id' => $refund->id,
                    'order_item_id' => $refundItem->order_item_id,
                ]);

                continue;
            }

            // Idempotency: the database UNIQUE (refund_id, order_item_id) is
            // the authoritative guard; this is a fast pre-check.
            if ($this->adjustmentRepository->existsForRefundItem((int) $refund->id, (int) $refundItem->order_item_id)) {
                continue;
            }

            $plan = $this->planReversal($commission, $refundItem, $refund);
            if (CommissionMath::cmp($plan->reversalAmount, '0') === 0) {
                continue;
            }

            $adjustment = $this->writeAdjustment($commission, $refundItem, $refund, $plan);

            if ($adjustment !== null) {
                $adjustments[] = $adjustment;
            }
        }

        return $adjustments;
    }

    private function planReversal(OrderItemCommission $commission, $refundItem, Refund $refund): ReversalPlan
    {
        $refundedLineGross = CommissionMath::add($refundItem->amount, $refundItem->tax_amount);

        // Ratio at scale 4, rounded once at the end.
        $ratio = '0.0000';
        if (CommissionMath::cmp($commission->gross_amount, '0') > 0) {
            $ratio = bcdiv($refundedLineGross, $commission->gross_amount, 4);
        }

        $rawReversal = bcmul($commission->commission_amount, $ratio, 4);

        return DB::transaction(function () use ($commission, $refundedLineGross, $ratio, $rawReversal): ReversalPlan {
            // Lock the commission row to serialize concurrent reversals.
            $locked = $this->commissionRepository->lockForReversal($commission->id);
            if ($locked === null) {
                return new ReversalPlan($commission->id, $refundedLineGross, $ratio, '0.0000', '0.00', $commission->commission_amount);
            }

            $alreadyReversed = $this->adjustmentRepository->sumReversedFor($commission->id);
            // alreadyReversed is negative — cap is amount + already (i.e. amount - |reversed|).
            $cap = bcadd($commission->commission_amount, $alreadyReversed, 2);

            if (bccomp($cap, '0') <= 0) {
                // Fully reversed already.
                return new ReversalPlan($commission->id, $refundedLineGross, $ratio, '0.0000', $alreadyReversed, '0.00');
            }

            $reversalAmount = CommissionMath::roundHalfUp($rawReversal, 2);

            // Cap the reversal at the remaining commission.
            if (bccomp($reversalAmount, $cap) > 0) {
                Log::warning('Commission reversal capped at remaining commission.', [
                    'commission_id' => $commission->id,
                    'requested' => $reversalAmount,
                    'capped_to' => $cap,
                ]);
                $reversalAmount = $cap;
            }

            return new ReversalPlan(
                orderItemCommissionId: $commission->id,
                refundedGross: $refundedLineGross,
                ratio: $ratio,
                reversalAmount: $reversalAmount,
                alreadyReversed: $alreadyReversed,
                cap: $cap,
            );
        });
    }

    private function writeAdjustment(OrderItemCommission $commission, $refundItem, Refund $refund, ReversalPlan $plan): ?CommissionAdjustment
    {
        return DB::transaction(function () use ($commission, $refundItem, $refund, $plan): ?CommissionAdjustment {
            try {
                $type = $this->isReturnRefund($refund)
                    ? CommissionAdjustmentType::RETURN
                    : CommissionAdjustmentType::REFUND;

                $adjustment = new CommissionAdjustment;
                $adjustment->tenant_id = $commission->tenant_id;
                $adjustment->vendor_id = $commission->vendor_id;
                $adjustment->order_id = $commission->order_id;
                $adjustment->order_item_id = $commission->order_item_id;
                $adjustment->refund_id = $refund->id;
                $adjustment->order_item_commission_id = $commission->id;
                $adjustment->type = $type->value;
                $adjustment->currency_id = $commission->currency_id;
                $adjustment->amount = CommissionMath::normalizeScale('-'.$plan->reversalAmount); // negative
                $adjustment->reason = $refund->reason;
                $adjustment->actor_type = $refund->settled_by_type;
                $adjustment->actor_id = $refund->settled_by_id;
                $adjustment->metadata = $plan->toArray();
                $adjustment->save();

                // Flip the commission to reversed when fully clawed back.
                $newRemaining = bcadd($commission->commission_amount, bcadd($plan->alreadyReversed, $plan->reversalAmount, 2), 2);
                if (bccomp($newRemaining, '0') <= 0) {
                    OrderItemCommission::where('id', $commission->id)
                        ->where('status', '!=', CommissionStatus::SETTLED->value)
                        ->update(['status' => CommissionStatus::REVERSED->value]);
                }

                CommissionReversed::dispatch(
                    $adjustment->id,
                    (int) $commission->tenant_id,
                    $commission->id,
                    (int) $refund->id,
                    $plan->reversalAmount,
                );

                return $adjustment;
            } catch (QueryException $e) {
                // Unique (refund_id, order_item_id) violation → idempotent replay.
                if ($this->isUniqueViolation($e)) {
                    Log::info('Commission reversal already applied — idempotent replay.', [
                        'refund_id' => $refund->id,
                        'order_item_id' => $refundItem->order_item_id,
                    ]);

                    return null;
                }
                throw $e;
            }
        });
    }

    /**
     * A refund is a "return" type when its underlying reason or source traces
     * to a return request. For now, derive from the refund's metadata or
     * reason; the ReturnService sets a marker when it initiates the refund.
     */
    private function isReturnRefund(Refund $refund): bool
    {
        // The Return module initiates refunds via RefundService::initiate()
        // with a reason like "return". A more robust marker would be a
        // dedicated column; this heuristic is documented in the README.
        $reason = strtolower((string) $refund->reason);

        return str_contains($reason, 'return');
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // SQLite (tests) returns code 19; MySQL returns 1062.
        return in_array($e->getCode(), ['19', '1062', '23000'], true);
    }
}
