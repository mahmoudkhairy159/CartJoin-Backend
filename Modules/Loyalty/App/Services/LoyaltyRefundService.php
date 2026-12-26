<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Loyalty\App\DTOs\RefundLoyaltyResult;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Loyalty\App\Enums\LoyaltyAccountStatus;
use Modules\Loyalty\App\Enums\LoyaltyOrderRedemptionStatus;
use Modules\Loyalty\App\Enums\LoyaltyRiskAlertStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Loyalty\App\Support\Money;
use Modules\Loyalty\App\Support\RefundEarningTarget;

/**
 * Exact item-allocation refund compensation. All persisted money is integer
 * minor units and all ratios use integer/bcmath floor arithmetic.
 */
final class LoyaltyRefundService implements LoyaltyRefundInterface
{
    public function __construct(
        private readonly LoyaltyProgramRepositoryInterface $programs,

        private readonly LoyaltyOperationsRepositoryInterface $operations,

        private LoyaltyReservationRepositoryInterface $reservations,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerService $ledgerService,
        private LoyaltyTierEvaluationService $tiers,
        private LoyaltyLotAllocationService $lots,
        private LoyaltyRedemptionService $redemptions,
        private RefundEarningTarget $targets,
        private LoyaltyAuditService $audit,
    ) {}

    public function applySuccessfulRefund(SuccessfulRefundData $data): RefundLoyaltyResult
    {
        $evaluateAccountId = null;
        $result = DB::transaction(function () use ($data, &$evaluateAccountId): RefundLoyaltyResult {
            $sourceKey = $data->sourceEventKey ?? 'refund:'.$data->refundId;
            $alreadyProcessed = $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('source_event_key', 'like', $sourceKey.':redemption:lot:%')
                ->exists()
                || $this->ledger->transactionQueryForTenant($data->tenantId)
                    ->where('source_event_key', 'like', $sourceKey.':earn:item:%')
                    ->exists();
            // Redemption restoration and earn reversal can become eligible at different times.
            // Each effect owns its idempotency; a prior restoration must not hide a later earning.

            $orderRedemption = $this->reservations->orderRedemptionQueryForTenant($data->tenantId)
                ->where('order_id', $data->orderId)
                ->lockForUpdate()
                ->latest('id')
                ->first();
            $account = $this->resolveAccount($data, $data->cumulativeItems !== null ? null : $orderRedemption);

            if ($account === null) {
                return new RefundLoyaltyResult(0, '0.00', 0, false);
            }

            $version = $this->resolveHistoricalVersion($data->tenantId, $account, $data->cumulativeItems !== null ? null : $orderRedemption);
            [$restoredPoints, $restoredValueMinor] = $data->cumulativeItems !== null ? [0, 0] : $this->restoreRedemption(
                $data,
                $account,
                $version,
                $orderRedemption,
                $sourceKey,
            );

            // Re-lock after a restoration credit so the floor calculation sees
            // the current projection rather than the pre-credit model snapshot.
            $account = $this->accounts->lockById($data->tenantId, $account->id)
                ?? throw new \RuntimeException('Loyalty account not found.');
            [$reversedPoints, $cappedAtFloor] = $data->restoreOnly ? [0, false] : $this->reverseItemEarnings(
                $data,
                $account,
                $version,
                $sourceKey,
            );

            if ($data->isOrderFullyRefunded && ! $data->restoreOnly) {
                [$bonusReversed, $bonusCapped] = $this->reverseFirstOrderBonus($data, $account, $version);
                $reversedPoints += $bonusReversed;
                $cappedAtFloor = $cappedAtFloor || $bonusCapped;
            }
            $evaluateAccountId = $reversedPoints > 0 || $data->cumulativeItems !== null ? (int) $account->id : null;

            return new RefundLoyaltyResult(
                redemptionRestoredPoints: $restoredPoints,
                redemptionRestoredValue: Money::fromMinor($restoredValueMinor),
                earnedReversedPoints: $reversedPoints,
                cappedAtFloor: $cappedAtFloor,
                wasReplay: $alreadyProcessed && $restoredPoints === 0 && $reversedPoints === 0,
            );
        }, 3);

        // BR-LY-013.5: a clawback can drop the account below its tier threshold,
        // so qualification is re-evaluated post-commit rather than waiting for
        // the nightly reconciliation job.
        if ($evaluateAccountId !== null) {
            $this->tiers->evaluateForAccount($data->tenantId, $evaluateAccountId);
        }

        return $result;
    }

    /** @return array{0:int,1:int} */
    private function restoreRedemption(
        SuccessfulRefundData $data,
        LoyaltyAccount $account,
        LoyaltyProgramVersion $version,
        ?OrderLoyaltyRedemption $redemption,
        string $sourceKey,
    ): array {
        if ($redemption === null) {
            return [0, 0];
        }

        $existing = $this->reservations->restorationExists($data->tenantId, (int) $redemption->id, $sourceKey)
            || $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('source_event_key', 'like', $sourceKey.':redemption:lot:%')->exists();
        if ($existing) {
            return [0, 0];
        }

        $itemsById = collect($data->items)->keyBy('orderItemId');
        $allocations = $this->reservations->orderAllocationQueryForTenant($data->tenantId)
            ->where('order_loyalty_redemption_id', $redemption->id)
            ->whereIn('order_item_id', $itemsById->keys())
            ->orderBy('allocation_order')
            ->lockForUpdate()
            ->get();

        $points = 0;
        $valueMinor = 0;
        $itemQuantities = [];
        foreach ($allocations as $allocation) {
            $item = $itemsById->get((int) $allocation->order_item_id);
            if ($item === null) {
                continue;
            }

            [$quantity, $allocationPoints, $allocationValue] = $this->restorationShare($allocation, $item->quantity);
            if ($quantity === 0) {
                continue;
            }

            $this->reservations->updateOrderRedemptionAllocation($allocation, [
                'restored_quantity' => (int) $allocation->restored_quantity + $quantity,
                'restored_points' => (int) $allocation->restored_points + $allocationPoints,
                'restored_value_minor' => (int) $allocation->restored_value_minor + $allocationValue,
            ]);
            $itemQuantities[(int) $allocation->order_item_id] = $quantity;
            $points += $allocationPoints;
            $valueMinor += $allocationValue;
        }

        $this->restoreConsumedLots(
            $data,
            $account,
            $version,
            $redemption,
            $sourceKey,
            $points,
            $valueMinor,
        );

        $this->reservations->recordRestoration([
            'tenant_id' => $data->tenantId,
            'order_loyalty_redemption_id' => $redemption->id,
            'source_key' => $sourceKey,
            'points' => $points,
            'value_minor' => $valueMinor,
            'item_quantities' => json_encode($itemQuantities, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        if ($points === 0 && $valueMinor === 0) {
            return [0, 0];
        }

        $restoredPoints = (int) $redemption->restored_points + $points;
        $this->reservations->updateOrderRedemption($redemption, [
            'restored_points' => $restoredPoints,
            'restored_value_minor' => (int) $redemption->restored_value_minor + $valueMinor,
            'status' => $restoredPoints >= (int) $redemption->points
                ? LoyaltyOrderRedemptionStatus::RESTORED->value
                : LoyaltyOrderRedemptionStatus::PARTIALLY_RESTORED->value,
        ]);

        return [$points, $valueMinor];
    }

    private function restoreConsumedLots(
        SuccessfulRefundData $data,
        LoyaltyAccount $account,
        LoyaltyProgramVersion $version,
        OrderLoyaltyRedemption $redemption,
        string $sourceKey,
        int $points,
        int $valueMinor,
    ): void {
        $remaining = $points;
        if ($remaining <= 0) {
            return;
        }

        $lotAllocations = $this->reservations->allocationQueryForTenant($data->tenantId)
            ->where('reservation_id', $redemption->reservation_id)
            ->with('pointLot')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($lotAllocations as $allocation) {
            if ($remaining <= 0) {
                break;
            }
            $restorable = max(0, (int) $allocation->points - (int) $allocation->restored_points);
            $restore = min($remaining, $restorable);
            if ($restore === 0) {
                continue;
            }
            $lot = $allocation->pointLot;
            if ($lot === null || (int) $lot->tenant_id !== (int) $data->tenantId
                || (int) $lot->loyalty_account_id !== (int) $account->id) {
                throw LoyaltyStateConflictException::for('reservation_not_active');
            }
            $originalExpiry = $lot->expires_at;
            $expiresAt = $originalExpiry?->isPast()
                ? now()->addDays(max(0, (int) $version->minimum_grace_days))
                : $originalExpiry;
            $eventKey = $sourceKey.':redemption:lot:'.$allocation->point_lot_id;
            $this->ledgerService->post(
                tenantId: $data->tenantId,
                accountId: $account->id,
                type: LoyaltyTransactionType::REDEMPTION_RESTORE,
                signedPoints: $restore,
                idempotencyKey: $eventKey,
                sourceEventKey: $eventKey,
                programVersionId: $version->id,
                context: [
                    'reference_type' => $data->refundId === null ? 'order' : 'refund',
                    'reference_id' => $data->refundId ?? $data->orderId,
                    'reversal_of_transaction_id' => $redemption->redemption_transaction_id,
                    'expires_at' => $expiresAt,
                    'calculation_snapshot' => [
                        'value_minor' => $valueMinor,
                        'original_point_lot_id' => $allocation->point_lot_id,
                    ],
                ],
            );
            $this->reservations->updateReservationAllocation($allocation, ['restored_points' => (int) $allocation->restored_points + $restore]);
            $remaining -= $restore;
        }

        if ($remaining > 0) {
            throw new \RuntimeException('Redemption restoration does not reconcile to the consumed lot allocation.');
        }
    }

    /** @return array{0:int,1:int,2:int} */
    private function restorationShare(OrderLoyaltyRedemptionAllocation $allocation, int $requestedQuantity): array
    {
        $originalQuantity = max(1, (int) $allocation->original_quantity);
        $remainingQuantity = max(0, $originalQuantity - (int) $allocation->restored_quantity);
        $quantity = min(max(0, $requestedQuantity), $remainingQuantity);
        if ($quantity === 0) {
            return [0, 0, 0];
        }

        $remainingPoints = max(0, (int) $allocation->points - (int) $allocation->restored_points);
        $remainingValue = max(0, (int) $allocation->value_minor - (int) $allocation->restored_value_minor);
        if ($quantity === $remainingQuantity) {
            return [$quantity, $remainingPoints, $remainingValue];
        }

        return [
            $quantity,
            intdiv((int) $allocation->points * $quantity, $originalQuantity),
            intdiv((int) $allocation->value_minor * $quantity, $originalQuantity),
        ];
    }

    /** @return array{0:int,1:bool} */
    private function reverseItemEarnings(
        SuccessfulRefundData $data,
        LoyaltyAccount $account,
        LoyaltyProgramVersion $version,
        string $sourceKey,
    ): array {
        if ($data->cumulativeItems !== null) {
            return $this->reverseCumulativeEarnings($data, $account, $version);
        }
        $totalReversed = 0;
        $cappedAtFloor = false;

        foreach ($data->items as $item) {
            $itemSourceKey = $sourceKey.':earn:item:'.$item->orderItemId;
            if ($this->ledger->findTransactionBySourceEventKey($data->tenantId, $itemSourceKey) !== null) {
                continue;
            }

            $earningTransactions = $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('loyalty_account_id', $account->id)
                ->where('type', LoyaltyTransactionType::PURCHASE_EARN->value)
                ->where('reference_type', 'order_item')
                ->where('reference_id', $item->orderItemId)
                ->get(['id', 'points', 'calculation_snapshot']);
            $earned = (int) $earningTransactions->sum('points');
            if ($earned <= 0) {
                continue;
            }

            $priorReversals = $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('loyalty_account_id', $account->id)
                ->where('type', LoyaltyTransactionType::EARN_REVERSAL->value)
                ->where('reference_type', 'order_item')
                ->where('reference_id', $item->orderItemId)
                ->get(['points', 'calculation_snapshot']);
            $alreadyReversed = abs((int) $priorReversals->sum('points'));
            $alreadyRefundedQuantity = (int) $priorReversals->sum(
                fn ($tx): int => (int) ($tx->calculation_snapshot['refund_quantity'] ?? 0)
            );
            $remaining = max(0, $earned - $alreadyReversed);
            $isFinalShare = $alreadyRefundedQuantity + $item->quantity >= $item->originalQuantity;
            $toReverse = $isFinalShare
                ? $remaining
                : min($remaining, intdiv($earned * $item->quantity, max(1, $item->originalQuantity)));
            $earnedSpendMinor = (int) $earningTransactions->sum(
                fn ($tx): int => (int) ($tx->calculation_snapshot['qualifying_spend_minor'] ?? 0)
            );
            $alreadyReversedSpendMinor = (int) $priorReversals->sum(
                fn ($tx): int => (int) ($tx->calculation_snapshot['qualifying_spend_minor_reversed'] ?? 0)
            );
            $remainingSpendMinor = max(0, $earnedSpendMinor - $alreadyReversedSpendMinor);
            $spendToReverseMinor = $isFinalShare
                ? $remainingSpendMinor
                : min(
                    $remainingSpendMinor,
                    intdiv($earnedSpendMinor * $item->quantity, max(1, $item->originalQuantity)),
                );

            $current = $this->accounts->lockById($data->tenantId, $account->id)
                ?? throw new \RuntimeException('Loyalty account not found.');
            $allowed = max(0, (int) $current->points_balance - (int) $version->negative_floor);
            if ($toReverse > $allowed) {
                $toReverse = $allowed;
                $cappedAtFloor = true;
            }
            if ($toReverse === 0) {
                continue;
            }

            // Unwind the lots the reversed points came from before posting the
            // ledger debit, keeping sum(lots.remaining) aligned with the balance.
            $lotsDebited = $this->lots->debitLots(
                $data->tenantId,
                (int) $account->id,
                $toReverse,
                $earningTransactions->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            );

            $this->ledgerService->post(
                tenantId: $data->tenantId,
                accountId: $account->id,
                type: LoyaltyTransactionType::EARN_REVERSAL,
                signedPoints: -$toReverse,
                idempotencyKey: $itemSourceKey,
                sourceEventKey: $itemSourceKey,
                programVersionId: $version->id,
                context: [
                    'reference_type' => 'order_item',
                    'reference_id' => $item->orderItemId,
                    'calculation_snapshot' => [
                        'refund_id' => $data->refundId,
                        'refund_quantity' => $item->quantity,
                        'original_quantity' => $item->originalQuantity,
                        'qualifying_spend_minor_reversed' => $spendToReverseMinor,
                        'lot_points_debited' => $lotsDebited,
                    ],
                    'qualifying_points_delta' => -$toReverse,
                    'qualifying_spend_minor_delta' => -$spendToReverseMinor,
                ],
            );
            $totalReversed += $toReverse;
        }

        return [$totalReversed, $cappedAtFloor];
    }

    /** @return array{0:int,1:bool} */
    private function reverseCumulativeEarnings(SuccessfulRefundData $data, LoyaltyAccount $account, LoyaltyProgramVersion $fallbackVersion): array
    {
        $total = 0;
        $anyCapped = false;
        foreach ($data->items as $item) {
            $refund = $data->cumulativeItems[$item->orderItemId] ?? null;
            if ($refund === null) {
                continue;
            }
            $earnings = $this->ledger->transactionQueryForTenant($data->tenantId)->where('loyalty_account_id', $account->id)
                ->where('type', LoyaltyTransactionType::PURCHASE_EARN->value)->where('reference_type', 'order_item')
                ->where('reference_id', $item->orderItemId)->get();
            if ($earnings->isEmpty()) {
                continue;
            }
            $desiredPoints = $desiredSpend = $desiredBase = 0;
            $rules = [];
            foreach ($earnings as $earn) {
                $snapshot = (array) ($earn->calculation_snapshot ?? []);
                $retained = $this->targets->remaining((int) $earn->points, $snapshot, $refund);
                $desiredPoints += max(0, (int) $earn->points - $retained['points']);
                $desiredSpend += max(0, (int) ($snapshot['qualifying_spend_minor'] ?? 0) - $retained['spend_minor']);
                $desiredBase += max(0, (int) ($snapshot['base_points'] ?? $earn->points) - $retained['base_points']);
                $rules[] = $retained['rule'];
            }
            $prior = $this->ledger->transactionQueryForTenant($data->tenantId)->where('loyalty_account_id', $account->id)
                ->where('type', LoyaltyTransactionType::EARN_REVERSAL->value)->where('reference_type', 'order_item')
                ->where('reference_id', $item->orderItemId)->get();
            $expired = $this->expiredAwardPoints($data->tenantId, $earnings->pluck('id')->all());
            $reversed = abs((int) $prior->sum('points'));
            $points = max(0, $desiredPoints - $expired - $reversed);
            $spend = max(0, $desiredSpend - (int) $prior->sum(fn ($p) => (int) ($p->calculation_snapshot['qualifying_spend_minor_reversed'] ?? 0)));
            $base = max(0, $desiredBase - (int) $prior->sum(fn ($p) => (int) ($p->calculation_snapshot['qualifying_base_points_reversed'] ?? abs((int) $p->points))));
            if ($points === 0 && $spend === 0 && $base === 0) {
                continue;
            }
            $version = $this->programs->versionQueryForTenant($data->tenantId)->whereKey($earnings->first()->program_version_id)->first()
                ?? $fallbackVersion;
            $current = $this->accounts->lockById($data->tenantId, (int) $account->id)
                ?? throw new \RuntimeException('Loyalty account not found.');
            $released = $points > max(0, (int) $current->points_balance - (int) $current->reserved_points) && (int) $current->reserved_points > 0
                ? $this->redemptions->releaseAccountReservationsForClawback($data->tenantId, (int) $account->id) : [];
            $current = $this->accounts->lockById($data->tenantId, (int) $account->id) ?? throw new \RuntimeException('Loyalty account not found.');
            $allowed = max(0, (int) $current->points_balance - ((int) $current->reserved_points > 0 ? (int) $current->reserved_points : (int) $version->negative_floor));
            $applied = min($points, $allowed);
            $key = 'refund-net:order:'.$data->orderId.':item:'.$item->orderItemId.':'.substr(hash('sha256',
                json_encode([$desiredPoints, $desiredSpend, $desiredBase, $reversed, $expired, $applied, $spend, $base], JSON_THROW_ON_ERROR)), 0, 32);
            if ($this->ledger->findTransactionBySourceEventKey($data->tenantId, $key) !== null) {
                $anyCapped = $anyCapped || $applied < $points;

                continue;
            }
            $capped = $applied < $points;
            $anyCapped = $anyCapped || $capped;
            $lots = $this->lots->debitLots($data->tenantId, (int) $account->id, $applied,
                $earnings->pluck('id')->map(fn ($id) => (int) $id)->all());
            $this->ledgerService->post($data->tenantId, (int) $account->id, LoyaltyTransactionType::EARN_REVERSAL,
                -$applied, $key, $key, (int) $version->id,
                ['reference_type' => 'order_item', 'reference_id' => $item->orderItemId,
                    'calculation_snapshot' => ['refund_id' => $data->refundId, 'covered_refund_ids' => $refund['refund_ids'],
                        'cumulative_refund_minor' => $refund['amount_minor'], 'cumulative_refunded_quantity' => $refund['refunded_quantity'],
                        'qualifying_spend_minor_reversed' => $spend, 'qualifying_base_points_reversed' => $base,
                        'requested_reversal_points' => $points, 'applied_reversal_points' => $applied,
                        'lot_points_debited' => $lots, 'rules' => array_values(array_unique($rules))],
                    'qualifying_points_delta' => -$base, 'qualifying_spend_minor_delta' => -$spend]);
            if ($capped || $released !== []) {
                $this->recordClawbackRisk($data, (int) $account->id, ['requested_points' => $points + $reversed,
                    'applied_points' => $applied + $reversed,
                    'floor' => (int) $version->negative_floor, 'released_reservation_ids' => $released, 'capped_at_floor' => $capped,
                    'ledger_source_key' => $key]);
            }
            $total += $applied;
        }

        return [$total, $anyCapped];
    }

    private function recordClawbackRisk(SuccessfulRefundData $data, int $accountId, array $evidence): void
    {
        $alert = $this->operations->riskAlertQueryForTenant($data->tenantId)
            ->where('loyalty_account_id', $accountId)->where('order_id', $data->orderId)->where('type', 1)
            ->whereIn('status', [LoyaltyRiskAlertStatus::OPEN->value,
                LoyaltyRiskAlertStatus::INVESTIGATING->value])->first();
        $sources = array_values(array_unique(array_filter(array_merge($alert?->evidence['ledger_source_keys'] ?? [],
            [$evidence['ledger_source_key'] ?? null]))));
        $evidence['capped_at_floor'] = (bool) ($evidence['capped_at_floor'] ?? false) || (bool) ($alert?->evidence['capped_at_floor'] ?? false);
        $payload = ['refund_id' => $data->refundId, 'severity' => 3,
            'evidence' => array_merge(['reason' => 'refund_clawback_constraint', 'ledger_source_keys' => $sources], $evidence)];
        if ($alert !== null) {
            $this->operations->updateRiskAlert($alert, $payload);
        } else {
            $alert = $this->operations->createRiskAlert(array_merge($payload, ['tenant_id' => $data->tenantId,
                'loyalty_account_id' => $accountId, 'order_id' => $data->orderId, 'type' => 1,
                'status' => LoyaltyRiskAlertStatus::OPEN->value,
                'public_id' => (string) Str::uuid()]));
        }
        if ($evidence['capped_at_floor']) {
            $account = $this->accounts->lockById($data->tenantId, $accountId)
                ?? throw new \RuntimeException('Loyalty account not found.');
            if ($account->status === LoyaltyAccountStatus::ACTIVE) {
                $this->accounts->updateAccount($account, ['status' => LoyaltyAccountStatus::SUSPENDED]);
                $this->audit->record($data->tenantId, 'account.suspended-for-clawback', 'loyalty_account', (string) $account->public_id,
                    actorType: 'system', reason: 'Reward reversal needs operator review before further redemption.',
                    before: ['status' => 1], after: ['status' => 2, 'risk_alert' => $alert->public_id, 'order_id' => $data->orderId]);
            }
        }
    }

    /** @return array{0:int,1:bool} */
    private function reverseFirstOrderBonus(SuccessfulRefundData $data, LoyaltyAccount $account, LoyaltyProgramVersion $version): array
    {
        $sourceKey = 'refund:first-order-bonus:order:'.$data->orderId;
        $bonuses = $this->ledger->transactionQueryForTenant($data->tenantId)->where('loyalty_account_id', $account->id)
            ->where('type', LoyaltyTransactionType::FIRST_ORDER_BONUS->value)->where('reference_type', 'order')
            ->where('reference_id', $data->orderId)->get();
        $previous = abs((int) $this->ledger->transactionQueryForTenant($data->tenantId)
            ->where('loyalty_account_id', $account->id)->where('type', LoyaltyTransactionType::EARN_REVERSAL->value)
            ->where('reference_type', 'order')->where('reference_id', $data->orderId)->sum('points'));
        $original = (int) $bonuses->sum('points') - $previous - $this->expiredAwardPoints($data->tenantId, $bonuses->pluck('id')->all());
        $sourceKey .= ':'.$previous;
        if ($original <= 0) {
            return [0, false];
        }
        $current = $this->accounts->lockById($data->tenantId, (int) $account->id)
            ?? throw new \RuntimeException('Loyalty account not found.');
        $version = $this->programs->versionQueryForTenant($data->tenantId)->whereKey($bonuses->first()->program_version_id)->first() ?? $version;
        $released = $original > max(0, (int) $current->points_balance - (int) $current->reserved_points) && (int) $current->reserved_points > 0
            ? $this->redemptions->releaseAccountReservationsForClawback($data->tenantId, (int) $account->id) : [];
        $current = $this->accounts->lockById($data->tenantId, (int) $account->id) ?? throw new \RuntimeException('Loyalty account not found.');
        $allowed = max(0, (int) $current->points_balance - ((int) $current->reserved_points > 0 ? (int) $current->reserved_points : (int) $version->negative_floor));
        $reverse = min($original, $allowed);
        if ($reverse < $original || $released !== []) {
            $this->recordClawbackRisk($data, (int) $account->id, ['requested_bonus_points' => $original + $previous,
                'applied_bonus_points' => $reverse + $previous,
                'floor' => (int) $version->negative_floor, 'released_reservation_ids' => $released,
                'capped_at_floor' => $reverse < $original, 'ledger_source_key' => $sourceKey]);
        }
        if ($reverse === 0) {
            return [0, true];
        }
        $debited = $this->lots->debitLots($data->tenantId, (int) $account->id, $reverse,
            $bonuses->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $this->ledgerService->post($data->tenantId, (int) $account->id, LoyaltyTransactionType::EARN_REVERSAL,
            -$reverse, $sourceKey, $sourceKey, $bonuses->first()->program_version_id,
            ['reference_type' => 'order', 'reference_id' => $data->orderId,
                'calculation_snapshot' => ['refund_id' => $data->refundId, 'first_order_bonus_reversed' => $reverse,
                    'lot_points_debited' => $debited]]);

        return [$reverse, $reverse < $original];
    }

    /** @param list<int> $transactionIds */
    private function expiredAwardPoints(int $tenantId, array $transactionIds): int
    {
        $lots = $this->ledger->lotQueryForTenant($tenantId)->whereIn('source_transaction_id', $transactionIds)->select('id');

        return abs((int) $this->ledger->transactionQueryForTenant($tenantId)
            ->where('type', LoyaltyTransactionType::EXPIRY_DEBIT->value)->where('reference_type', 'loyalty_point_lot')
            ->whereIn('reference_id', $lots)->sum('points'));
    }

    private function resolveAccount(SuccessfulRefundData $data, ?OrderLoyaltyRedemption $redemption): ?LoyaltyAccount
    {
        $accountId = $redemption?->loyalty_account_id;
        if ($accountId === null) {
            $accountId = $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('type', LoyaltyTransactionType::PURCHASE_EARN->value)
                ->where('reference_type', 'order_item')
                ->whereIn('reference_id', collect($data->items)->pluck('orderItemId'))
                ->value('loyalty_account_id');
        }

        if ($accountId === null) {
            $accountId = $this->ledger->transactionQueryForTenant($data->tenantId)
                ->where('type', LoyaltyTransactionType::FIRST_ORDER_BONUS->value)
                ->where('reference_type', 'order')->where('reference_id', $data->orderId)->value('loyalty_account_id');
        }

        return $accountId === null ? null : $this->accounts->lockById($data->tenantId, (int) $accountId);
    }

    private function resolveHistoricalVersion(
        int $tenantId,
        LoyaltyAccount $account,
        ?OrderLoyaltyRedemption $redemption,
    ): LoyaltyProgramVersion {
        $versionId = $redemption?->program_version_id
            ?? $this->ledger->transactionQueryForTenant($tenantId)
                ->where('loyalty_account_id', $account->id)
                ->whereNotNull('program_version_id')
                ->latest('id')
                ->value('program_version_id');

        return $this->programs->versionQueryForTenant($tenantId)
            ->whereKey($versionId)
            ->firstOrFail();
    }
}
