<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\DTOs\RefundLoyaltyResult;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Loyalty\App\Enums\LoyaltyOrderRedemptionStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Repositories\LoyaltyReservationRepository;
use Modules\Loyalty\App\Support\Money;

/**
 * Exact item-allocation refund compensation. All persisted money is integer
 * minor units and all ratios use integer/bcmath floor arithmetic.
 */
final class LoyaltyRefundService implements LoyaltyRefundInterface
{
    public function __construct(
        private LoyaltyReservationRepository $reservations,
        private LoyaltyLedgerRepository $ledger,
        private LoyaltyAccountRepository $accounts,
        private LoyaltyLedgerService $ledgerService,
        private LoyaltyTierEvaluationService $tiers,
        private LoyaltyLotAllocationService $lots,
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
            if ($alreadyProcessed) {
                return new RefundLoyaltyResult(0, '0.00', 0, false, wasReplay: true);
            }

            $orderRedemption = $this->reservations->orderRedemptionQueryForTenant($data->tenantId)
                ->where('order_id', $data->orderId)
                ->lockForUpdate()
                ->latest('id')
                ->first();
            $account = $this->resolveAccount($data, $orderRedemption);

            if ($account === null) {
                return new RefundLoyaltyResult(0, '0.00', 0, false);
            }

            $version = $this->resolveHistoricalVersion($data->tenantId, $account, $orderRedemption);
            [$restoredPoints, $restoredValueMinor] = $this->restoreRedemption(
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
            [$reversedPoints, $cappedAtFloor] = $this->reverseItemEarnings(
                $data,
                $account,
                $version,
                $sourceKey,
            );

            $evaluateAccountId = $reversedPoints > 0 ? (int) $account->id : null;

            return new RefundLoyaltyResult(
                redemptionRestoredPoints: $restoredPoints,
                redemptionRestoredValue: Money::fromMinor($restoredValueMinor),
                earnedReversedPoints: $reversedPoints,
                cappedAtFloor: $cappedAtFloor,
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

        $existing = $this->ledger->transactionQueryForTenant($data->tenantId)
            ->where('source_event_key', 'like', $sourceKey.':redemption:lot:%')
            ->exists();
        if ($existing) {
            return [0, 0];
        }

        $itemsById = collect($data->items)->keyBy('orderItemId');
        $allocations = OrderLoyaltyRedemptionAllocation::query()
            ->where('tenant_id', $data->tenantId)
            ->where('order_loyalty_redemption_id', $redemption->id)
            ->whereIn('order_item_id', $itemsById->keys())
            ->orderBy('allocation_order')
            ->lockForUpdate()
            ->get();

        $points = 0;
        $valueMinor = 0;
        foreach ($allocations as $allocation) {
            $item = $itemsById->get((int) $allocation->order_item_id);
            if ($item === null) {
                continue;
            }

            [$quantity, $allocationPoints, $allocationValue] = $this->restorationShare($allocation, $item->quantity);
            if ($quantity === 0) {
                continue;
            }

            $allocation->update([
                'restored_quantity' => (int) $allocation->restored_quantity + $quantity,
                'restored_points' => (int) $allocation->restored_points + $allocationPoints,
                'restored_value_minor' => (int) $allocation->restored_value_minor + $allocationValue,
            ]);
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

        $redemption->increment('restored_points', $points);
        $redemption->increment('restored_value_minor', $valueMinor);
        $redemption->refresh();
        $redemption->update([
            'status' => (int) $redemption->restored_points >= (int) $redemption->points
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

        $lotAllocations = LoyaltyReservationAllocation::query()
            ->where('tenant_id', $data->tenantId)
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
            $originalExpiry = $allocation->pointLot?->expires_at;
            $expiresAt = $originalExpiry !== null && $originalExpiry->isFuture()
                ? $originalExpiry
                : now()->addDays(max(0, (int) $version->minimum_grace_days));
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
                    'reference_type' => 'refund',
                    'reference_id' => $data->refundId,
                    'reversal_of_transaction_id' => $redemption->redemption_transaction_id,
                    'expires_at' => $expiresAt,
                    'calculation_snapshot' => [
                        'value_minor' => $valueMinor,
                        'original_point_lot_id' => $allocation->point_lot_id,
                    ],
                ],
            );
            $allocation->update(['restored_points' => (int) $allocation->restored_points + $restore]);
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

        return LoyaltyProgramVersion::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($versionId)
            ->firstOrFail();
    }
}
