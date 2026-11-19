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
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;
use Modules\Refund\App\Enums\RefundStatus;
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
        private readonly SettledRefundLinesReadInterface $refundLines,
    ) {}

    public function execute(Refund $refund): array
    {
        if ($refund->status !== RefundStatus::SUCCEEDED) {
            throw new \DomainException('Only confirmed succeeded refunds may reverse commission.');
        }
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
            if ((int) $commission->order_id !== (int) $refund->order_id || (int) $commission->currency_id !== (int) $refund->currency_id) {
                throw new \DomainException('Refund and original commission scope do not match.');
            }

            // Idempotency: the database UNIQUE (refund_id, order_item_id) is
            // the authoritative guard; this is a fast pre-check.
            if ($this->adjustmentRepository->existsForRefundItem((int) $refund->id, (int) $refundItem->order_item_id)) {
                continue;
            }

            $adjustment = $this->reverseCommissionItem($commission, $refundItem, $refund);

            if ($adjustment !== null) {
                $adjustments[] = $adjustment;
            }
        }

        return $adjustments;
    }

    private function reverseCommissionItem(OrderItemCommission $commission, $refundItem, Refund $refund): ?CommissionAdjustment
    {
        try {
            return DB::transaction(function () use ($commission, $refundItem, $refund): ?CommissionAdjustment {
                if ($this->adjustmentRepository->existsForRefundItem((int) $refund->id, (int) $refundItem->order_item_id)) {
                    return null;
                }

                // Lock the commission row to serialize concurrent reversals.
                $locked = $this->commissionRepository->lockForReversal($commission->id);
                if ($locked === null) {
                    return null;
                }

                $refundedLineGross = CommissionMath::add($refundItem->amount, $refundItem->tax_amount);
                $ratio = '0.0000';
                if (CommissionMath::cmp($locked->gross_amount, '0') > 0) {
                    $ratio = bcdiv($refundedLineGross, $locked->gross_amount, 4);
                }

                $rawReversal = bcmul($locked->commission_amount, $ratio, 4);
                $alreadyReversed = $this->adjustmentRepository->sumReversedFor((int) $locked->tenant_id, (int) $locked->id);
                // alreadyReversed is signed and negative; adding it yields the remaining headroom.
                $cap = bcadd($locked->commission_amount, $alreadyReversed, 2);

                if (bccomp($cap, '0') <= 0) {
                    return null;
                }

                $reversalAmount = CommissionMath::roundHalfUp($rawReversal, 2);
                $actualRefunded = $this->refundLines->succeededGrossForItem((int) $locked->tenant_id, (int) $locked->order_id, (int) $locked->order_item_id, (int) $locked->currency_id);
                if (bccomp($actualRefunded, (string) $locked->gross_amount, 2) >= 0) {
                    $reversalAmount = $cap;
                }

                // Cap the reversal at the remaining commission.
                if (bccomp($reversalAmount, $cap) > 0) {
                    Log::warning('Commission reversal capped at remaining commission.', [
                        'commission_id' => $locked->id,
                        'requested' => $reversalAmount,
                        'capped_to' => $cap,
                    ]);
                    $reversalAmount = $cap;
                }

                if (CommissionMath::cmp($reversalAmount, '0') === 0) {
                    return null;
                }

                $type = $this->isReturnRefund($refund)
                    ? CommissionAdjustmentType::RETURN
                    : CommissionAdjustmentType::REFUND;

                $plan = new ReversalPlan(
                    orderItemCommissionId: (int) $locked->id,
                    refundedGross: $refundedLineGross,
                    ratio: $ratio,
                    reversalAmount: $reversalAmount,
                    alreadyReversed: $alreadyReversed,
                    cap: $cap,
                );

                $adjustment = new CommissionAdjustment;
                $adjustment->tenant_id = $locked->tenant_id;
                $adjustment->vendor_id = $locked->vendor_id;
                $adjustment->order_id = $locked->order_id;
                $adjustment->order_item_id = $locked->order_item_id;
                $adjustment->refund_id = $refund->id;
                $adjustment->order_item_commission_id = $locked->id;
                $adjustment->type = $type->value;
                $adjustment->currency_id = $locked->currency_id;
                $adjustment->amount = CommissionMath::normalizeScale('-'.$reversalAmount);
                $adjustment->reason = $refund->reason;
                $adjustment->actor_type = $refund->settled_by_type;
                $adjustment->actor_id = $refund->settled_by_id;
                $adjustment->metadata = $plan->toArray();
                $adjustment->save();

                // Flip the commission to reversed when fully clawed back.
                $signedReversed = $this->adjustmentRepository->sumReversedFor((int) $locked->tenant_id, (int) $locked->id);
                $newRemaining = bcadd($locked->commission_amount, $signedReversed, 2);
                if (bccomp($newRemaining, '0') <= 0) {
                    OrderItemCommission::where('id', $locked->id)
                        ->where('status', '!=', CommissionStatus::SETTLED->value)
                        ->update(['status' => CommissionStatus::REVERSED->value]);
                }

                CommissionReversed::dispatch(
                    $adjustment->id,
                    (int) $locked->tenant_id,
                    (int) $locked->id,
                    (int) $refund->id,
                    $reversalAmount,
                );

                return $adjustment;
            });
        } catch (QueryException $e) {
            // Unique (refund_id, order_item_id) violation -> idempotent replay.
            if ($this->isUniqueViolation($e)) {
                Log::info('Commission reversal already applied — idempotent replay.', [
                    'refund_id' => $refund->id,
                    'order_item_id' => $refundItem->order_item_id,
                ]);

                return null;
            }
            throw $e;
        }
    }

    /**
     * A refund is a "return" type when its RefundCommand carries a typed
     * `return` source (DATA-001). Rows predating that column (no command,
     * or a command with no source_type) fall back to the historical
     * reason-text heuristic so pre-existing data keeps classifying the same
     * way it always did.
     */
    private function isReturnRefund(Refund $refund): bool
    {
        $sourceType = $refund->command?->source_type;

        if ($sourceType !== null) {
            return $sourceType === 'return';
        }

        $reason = strtolower((string) $refund->reason);

        return str_contains($reason, 'return');
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // SQLite (tests) returns code 19; MySQL returns 1062.
        return in_array($e->getCode(), ['19', '1062', '23000'], true);
    }
}
