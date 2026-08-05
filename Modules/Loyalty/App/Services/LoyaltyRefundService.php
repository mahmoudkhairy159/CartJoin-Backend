<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Loyalty\App\DTOs\RefundLoyaltyResult;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Loyalty\App\Enums\LoyaltyOrderRedemptionStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;

/**
 * Refund compensation: proportional redemption restoration + earned-point
 * reversal, bounded negative floor, duplicate protection via source keys.
 */
final class LoyaltyRefundService implements LoyaltyRefundInterface
{
    public function __construct(
        private LoyaltyReservationRepositoryInterface $reservations,
        private LoyaltyLedgerRepositoryInterface $ledger,
        private LoyaltyAccountRepositoryInterface $accounts,
        private LoyaltyLedgerService $ledgerService,
        private LoyaltyEligibilityService $eligibility,
    ) {}

    public function applySuccessfulRefund(SuccessfulRefundData $data): RefundLoyaltyResult
    {
        return DB::transaction(function () use ($data): RefundLoyaltyResult {
            $sourceKey = 'refund:'.$data->refundId;

            // Duplicate protection across replayed refund events.
            $existingReversal = $this->ledger->findTransactionBySourceEventKey($data->tenantId, $sourceKey.':redemption')
                ?? $this->ledger->findTransactionBySourceEventKey($data->tenantId, $sourceKey.':earn');
            if ($existingReversal !== null) {
                return new RefundLoyaltyResult(0, '0.00', 0, false, wasReplay: true);
            }

            $account = $this->resolveAccount($data);
            $version = $this->eligibility->resolveActiveVersion($data->tenantId, $account->loyalty_program_id);
            $floor = (int) $version->negative_floor;

            $redemptionRestoredPoints = 0;
            $redemptionRestoredValue = '0.00';
            $earnedReversedPoints = 0;
            $cappedAtFloor = false;

            // 1) Restore the proportional redemption share for refunded items.
            $orderRedemption = $this->reservations->orderRedemptionQueryForTenant($data->tenantId)
                ->where('order_id', $data->orderId)
                ->latest('id')->first();
            if ($orderRedemption !== null && $orderRedemption->status !== LoyaltyOrderRedemptionStatus::RESTORED->value) {
                $restoreRatio = $this->restoreRatioForRefundedItems($data);
                if ($restoreRatio > 0) {
                    $restorePoints = (int) round($orderRedemption->points * $restoreRatio);
                    $restoreValue = bcmul((string) $orderRedemption->value_minor, (string) $restoreRatio, 2);
                    if ($restorePoints > 0) {
                        $this->ledgerService->post(
                            tenantId: $data->tenantId,
                            accountId: $account->id,
                            type: LoyaltyTransactionType::REDEMPTION_RESTORE,
                            signedPoints: $restorePoints,
                            idempotencyKey: 'refund:'.$data->refundId.':redemption',
                            sourceEventKey: $sourceKey.':redemption',
                            programVersionId: $version->id,
                            context: [
                                'reference_type' => 'refund',
                                'reference_id' => $data->refundId,
                                'reversal_of_transaction_id' => $orderRedemption->redemption_transaction_id,
                            ],
                        );
                        $redemptionRestoredPoints = $restorePoints;
                        $redemptionRestoredValue = $restoreValue;
                    }
                }
            }

            // 2) Reverse earned points proportional to refunded items, bounded by floor.
            $earnReversalRatio = $restoreRatio ?? 0;
            if ($earnReversalRatio > 0) {
                $earnedOnOrder = (int) $this->ledger->transactionQueryForTenant($data->tenantId)
                    ->where('loyalty_account_id', $account->id)
                    ->whereIn('type', [LoyaltyTransactionType::PURCHASE_EARN->value, LoyaltyTransactionType::FIRST_ORDER_BONUS->value])
                    ->where(function ($q) use ($data): void {
                        $q->where('reference_type', 'order')->where('reference_id', $data->orderId)
                            ->orWhere(function ($q2) use ($data): void {
                                $q2->where('reference_type', 'order_item')->whereIn('reference_id', collect($data->items)->pluck('orderItemId')->all());
                            });
                    })
                    ->sum('points');
                $toReverse = (int) round(max(0, $earnedOnOrder) * $earnReversalRatio);
                if ($toReverse > 0) {
                    $newBalance = (int) $account->points_balance - $toReverse;
                    if ($newBalance < $floor) {
                        $toReverse = max(0, (int) $account->points_balance - $floor);
                        $cappedAtFloor = true;
                    }
                    if ($toReverse > 0) {
                        $this->ledgerService->post(
                            tenantId: $data->tenantId,
                            accountId: $account->id,
                            type: LoyaltyTransactionType::EARN_REVERSAL,
                            signedPoints: -$toReverse,
                            idempotencyKey: 'refund:'.$data->refundId.':earn',
                            sourceEventKey: $sourceKey.':earn',
                            programVersionId: $version->id,
                            context: [
                                'reference_type' => 'refund',
                                'reference_id' => $data->refundId,
                            ],
                        );
                        $earnedReversedPoints = $toReverse;
                    }
                }
            }

            return new RefundLoyaltyResult(
                redemptionRestoredPoints: $redemptionRestoredPoints,
                redemptionRestoredValue: $redemptionRestoredValue,
                earnedReversedPoints: $earnedReversedPoints,
                cappedAtFloor: $cappedAtFloor,
            );
        }, 3);
    }

    private function resolveAccount(SuccessfulRefundData $data): LoyaltyAccount
    {
        // Resolve account from the order's redemption.
        $orderRedemption = $this->reservations->orderRedemptionQueryForTenant($data->tenantId)
            ->where('order_id', $data->orderId)
            ->latest('id')->first();
        $accountId = $orderRedemption?->loyalty_account_id;
        if ($accountId === null) {
            // No loyalty redemption on this order; resolve via program/user not known here.
            throw new \RuntimeException('No loyalty account for refund.');
        }
        $account = $this->accounts->lockById($data->tenantId, $accountId);
        if ($account === null) {
            throw new \RuntimeException('Loyalty account not found.');
        }

        return $account;
    }

    /**
     * The ratio of refunded value to order value, bounded to [0,1].
     */
    private function restoreRatioForRefundedItems(SuccessfulRefundData $data): float
    {
        $refunded = bcadd(array_reduce($data->items, fn ($c, $i) => bcadd($c, $i->amount, 2), '0.00'), '0.00', 2);
        $orderTotal = (string) ($this->reservations->orderRedemptionQueryForTenant($data->tenantId)
            ->where('order_id', $data->orderId)->latest('id')->first()?->value_minor ?? '0.00');
        if (bccomp($orderTotal, '0.00', 2) <= 0) {
            return 0.0;
        }

        return min(1.0, max(0.0, (float) bcdiv($refunded, $orderTotal, 8)));
    }
}
