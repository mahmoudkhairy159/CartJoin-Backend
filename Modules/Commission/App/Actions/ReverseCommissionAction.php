<?php

declare(strict_types=1);

namespace Modules\Commission\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Contracts\CommissionAdjustmentRepositoryInterface;
use Modules\Commission\App\Contracts\OrderItemCommissionRepositoryInterface;
use Modules\Commission\App\DTOs\ReversalPlan;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Events\CommissionReversed;
use Modules\Commission\App\Exceptions\CommissionConfigurationException;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;

/**
 * Proportional, append-only reversal of commission for a refund.
 *
 * Each succeeded refund owns the change in the rounded cumulative fee target
 * at its position in the proven refund chronology.
 */
final class ReverseCommissionAction
{
    public function __construct(
        private readonly OrderItemCommissionRepositoryInterface $commissionRepository,
        private readonly CommissionAdjustmentRepositoryInterface $adjustmentRepository,
        private readonly SettledRefundLinesReadInterface $refundLines,
        private readonly CommissionRuleResolver $ruleResolver,
    ) {}

    public function execute(Refund $refund): array
    {
        if ($refund->status !== RefundStatus::SUCCEEDED) {
            throw new \DomainException('Only confirmed succeeded refunds may reverse commission.');
        }
        $tenantId = (int) $refund->tenant_id;

        return DB::transaction(function () use ($refund, $tenantId): array {
            // Refund success, fee publication, availability and statement close
            // use the same lock before reading their financial inputs.
            $this->adjustmentRepository->lockTenantForPosting($tenantId);
            $adjustments = [];
            $refundOrder = null;
            foreach ($refund->items as $refundItem) {
                if ($this->adjustmentRepository->existsForRefundItem($tenantId, (int) $refund->id, (int) $refundItem->order_item_id)) {
                    continue;
                }
                $commission = $this->commissionRepository->findByOrderItem($tenantId, (int) $refundItem->order_item_id);
                if ($commission === null) {
                    // BE-4: a missing snapshot no longer silently defers the
                    // clawback. The reversal is computed from the vendor's
                    // CURRENT commission rule and flagged as such in the
                    // reversal metadata; only a resolution that genuinely
                    // cannot be computed keeps the old skip-and-log path.
                    $refundOrder ??= $this->commissionRepository->findScopedOrder((int) $refund->order_id, $tenantId);
                    if ($refundOrder === null || (int) $refundOrder->currency_id !== (int) $refund->currency_id) {
                        throw new \DomainException('Refund and order currency do not match.');
                    }
                    $computed = $this->computedReversal($refund, $refundItem);
                    if ($computed !== null) {
                        $adjustments[] = $computed;
                    } else {
                        Log::info('Commission reversal awaits the original snapshot.', [
                            'refund_id' => $refund->id,
                            'order_item_id' => $refundItem->order_item_id,
                        ]);
                    }

                    continue;
                }
                if ((int) $commission->order_id !== (int) $refund->order_id || (int) $commission->currency_id !== (int) $refund->currency_id) {
                    throw new \DomainException('Refund and original commission scope do not match.');
                }
                $adjustment = $this->reverseCommissionItem($commission, (int) $refundItem->id, $refund);
                if ($adjustment !== null) {
                    $adjustments[] = $adjustment;
                }
            }

            return $adjustments;
        });
    }

    /**
     * BE-4: snapshot-less reversal computed from the vendor's current
     * commission rule (percentage rules only — a fixed-amount rule cannot
     * be prorated onto a partial refund without guessing a per-unit basis).
     * The amount is capped at the refunded gross so the reversal can never
     * exceed the fee that gross could plausibly have carried.
     */
    private function computedReversal(Refund $refund, RefundItem $refundItem): ?CommissionAdjustment
    {
        $orderItem = $refundItem->orderItem;
        if ($orderItem !== null && ((int) $orderItem->tenant_id !== (int) $refund->tenant_id
            || (int) $orderItem->order_id !== (int) $refund->order_id)) {
            throw new \DomainException('Refund and order item scope do not match.');
        }
        $vendorId = $orderItem?->vendor_id === null ? null : (int) $orderItem->vendor_id;
        if ($vendorId === null || $vendorId <= 0) {
            return null;
        }

        try {
            $rate = $this->ruleResolver->resolve(
                (int) $refund->tenant_id,
                $vendorId,
                productId: $orderItem->product_id === null ? null : (int) $orderItem->product_id,
                currencyId: (int) $refund->currency_id,
            );
        } catch (CommissionConfigurationException) {
            return null;
        }

        if ($rate->type !== CommissionRuleType::PERCENTAGE) {
            return null;
        }

        $gross = bcadd((string) $refundItem->amount, (string) $refundItem->tax_amount, 2);
        if (bccomp($gross, '0', 2) <= 0) {
            return null;
        }

        $amount = CommissionMath::roundHalfUp(bcdiv(bcmul($gross, $rate->value, 4), '100', 6), 2);
        if (bccomp($amount, $gross, 2) > 0) {
            $amount = $gross;
        }
        if (bccomp($amount, '0', 2) <= 0) {
            return null;
        }

        $settledAt = CarbonImmutable::parse($refund->settled_at ?? now(), 'UTC')->utc();

        $adjustment = new CommissionAdjustment;
        $adjustment->tenant_id = (int) $refund->tenant_id;
        $adjustment->vendor_id = $vendorId;
        $adjustment->order_id = (int) $refund->order_id;
        $adjustment->order_item_id = (int) $refundItem->order_item_id;
        $adjustment->refund_id = (int) $refund->id;
        $adjustment->order_item_commission_id = null;
        $adjustment->type = $this->isReturnRefund($refund) ? CommissionAdjustmentType::RETURN->value : CommissionAdjustmentType::REFUND->value;
        $adjustment->currency_id = (int) $refund->currency_id;
        $adjustment->amount = bcsub('0.00', $amount, 2);
        $adjustment->reason = $refund->reason;
        $adjustment->actor_type = $refund->settled_by_type;
        $adjustment->actor_id = $refund->settled_by_id;
        $adjustment->fee_effective_at = $settledAt->format('Y-m-d H:i:s.u');
        $adjustment->metadata = [
            'computed_from_current_rule' => true,
            'rate_source' => $rate->source->value,
            'rate_value' => $rate->value,
            'refunded_gross' => $gross,
            'reversal_amount' => $amount,
        ];
        $this->adjustmentRepository->persist($adjustment);

        Log::warning('Commission reversal computed from the current rule — original snapshot missing.', [
            'refund_id' => $refund->id,
            'order_item_id' => $refundItem->order_item_id,
            'vendor_id' => $vendorId,
            'rate_source' => $rate->source->value,
        ]);

        return $adjustment;
    }

    private function reverseCommissionItem(OrderItemCommission $commission, int $refundItemId, Refund $refund): ?CommissionAdjustment
    {
        $locked = $this->commissionRepository->lockForReversal((int) $commission->tenant_id, $commission->id);
        if ($locked === null || CommissionMath::cmp($locked->gross_amount, '0') <= 0) {
            return null;
        }

        $recorded = $this->adjustmentRepository->reversalsForOriginal($locked);
        $alreadyReversed = array_reduce($recorded, fn (string $sum, string $amount): string => bcadd($sum, $amount, 2), '0.00');
        $cap = bcadd($locked->commission_amount, $alreadyReversed, 2);
        if (CommissionMath::cmp($cap, '0') <= 0) {
            return null;
        }

        $history = $this->refundLines->forFeeReversal((int) $locked->tenant_id, (int) $locked->vendor_id,
            (int) $locked->currency_id, (int) $locked->order_id, (int) $locked->order_item_id);
        $cumulativeGross = '0.00';
        $priorAllocation = '0.00';
        foreach ($history as $line) {
            $cumulativeGross = bcadd($cumulativeGross, $line['gross_amount'], 2);
            $target = CommissionMath::cmp($cumulativeGross, $locked->gross_amount) >= 0
                ? (string) $locked->commission_amount
                : CommissionMath::roundHalfUp(bcdiv(bcmul($locked->commission_amount, $cumulativeGross, 4), $locked->gross_amount, 6), 2);

            if ($line['id'] === $refundItemId && $line['refund_id'] === (int) $refund->id) {
                $delta = bcsub($target, $priorAllocation, 2);
                $amount = CommissionMath::cmp($delta, $cap) <= 0 ? $delta : $cap;
                if (CommissionMath::cmp($amount, '0') <= 0) {
                    return null;
                }

                $plan = new ReversalPlan((int) $locked->id, $line['gross_amount'], bcdiv($line['gross_amount'], $locked->gross_amount, 6),
                    $amount, $alreadyReversed, $cap);

                return $this->appendReversal($locked, $refund, $plan, $line['settled_at']);
            }
            if (isset($recorded[$line['refund_id']])) {
                // Preserve the amount of an existing immutable (possibly legacy) entry.
                $priorAllocation = bcsub($priorAllocation, $recorded[$line['refund_id']], 2);
            } elseif (CommissionMath::cmp($target, $priorAllocation) > 0) {
                // Reserve missing earlier entries even when the queue delivers a later refund first.
                $priorAllocation = $target;
            }
        }

        return null;
    }

    private function appendReversal(OrderItemCommission $commission, Refund $refund, ReversalPlan $plan, string $settledAt): CommissionAdjustment
    {
        $adjustment = new CommissionAdjustment;
        $adjustment->tenant_id = $commission->tenant_id;
        $adjustment->vendor_id = $commission->vendor_id;
        $adjustment->order_id = $commission->order_id;
        $adjustment->order_item_id = $commission->order_item_id;
        $adjustment->refund_id = $refund->id;
        $adjustment->order_item_commission_id = $commission->id;
        $adjustment->type = $this->isReturnRefund($refund) ? CommissionAdjustmentType::RETURN->value : CommissionAdjustmentType::REFUND->value;
        $adjustment->currency_id = $commission->currency_id;
        $adjustment->amount = bcsub('0.00', $plan->reversalAmount, 2);
        $adjustment->reason = $refund->reason;
        $adjustment->actor_type = $refund->settled_by_type;
        $adjustment->actor_id = $refund->settled_by_id;
        $adjustment->fee_effective_at = CarbonImmutable::parse($settledAt, 'UTC')->utc()->format('Y-m-d H:i:s.u');
        $adjustment->metadata = $plan->toArray();
        $this->adjustmentRepository->persist($adjustment);

        if (CommissionMath::cmp($plan->reversalAmount, $plan->cap) === 0) {
            $this->commissionRepository->markReversedIfUnsettled($commission);
        }

        CommissionReversed::dispatch(
            $adjustment->id,
            (int) $commission->tenant_id,
            (int) $commission->id,
            (int) $refund->id,
            $plan->reversalAmount,
        );

        return $adjustment;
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
}
