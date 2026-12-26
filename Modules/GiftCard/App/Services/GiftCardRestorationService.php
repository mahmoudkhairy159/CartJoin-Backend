<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Events\GiftCardValueRestored;
use Modules\GiftCard\App\Exceptions\GiftCardRefundSettlementException;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardRefundAllocation;
use Modules\GiftCard\App\Models\GiftCardTransaction;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

final class GiftCardRestorationService
{
    public function __construct(
        private GiftCardRepositoryInterface $cards,
        private GiftCardLedgerService $ledger,
        private GiftCardIssuanceService $issuance,
        private OrderGiftCardRedemptionRepositoryInterface $captures,
        private GiftCardTransactionRepositoryInterface $entries,
        private OrderFulfillmentRepositoryInterface $orders,
    ) {}

    public function restore(int $tenantId, int $redemptionId, string $amount, string $sourceEventKey): void
    {
        DB::transaction(function () use ($tenantId, $redemptionId, $amount, $sourceEventKey): void {
            $this->cards->lockTenant($tenantId);
            $redemption = $this->captures->queryForTenant($tenantId)->whereKey($redemptionId)
                ->lockForUpdate()->firstOrFail();
            $card = $this->lockCard($redemption);
            $previous = $this->entries->lockByKey($tenantId, 'restore:'.$sourceEventKey);
            if ($previous !== null) {
                abort_unless(
                    (int) $previous->gift_card_id === (int) $card->id
                    && (int) ($previous->metadata['redemption_id'] ?? 0) === $redemptionId
                    && $previous->entry_type === GiftCardTransactionType::RESTORATION_CREDIT
                    && bccomp((string) $previous->amount, $amount, 2) === 0,
                    409,
                    __('giftcard::app.ledger_conflict'),
                );

                return;
            }

            $this->assertHeadroom($redemption, $amount);
            if (! $this->canCreditOriginal($card)) {
                throw new GiftCardRefundSettlementException('refund_card_unavailable');
            }
            $this->creditOriginal($card, $redemption, $amount, $sourceEventKey);
            $this->recordProjection($redemption, $card, $amount);
        }, 3);
    }

    public function restoreRefund(int $tenantId, int $orderId, int $refundId, string $amount): void
    {
        DB::transaction(function () use ($tenantId, $orderId, $refundId, $amount): void {
            $order = $this->orders->lockOrder($tenantId, $orderId);
            $refund = $this->captures->lockRefund($tenantId, $orderId, $refundId);
            if ($refund->funding_rail !== RefundFundingRail::GIFT_CARD
                || (int) $refund->currency_id !== (int) $order->currency_id
                || bccomp($amount, (string) $refund->amount, 2) !== 0
                || bccomp($amount, '0', 2) <= 0) {
                throw new GiftCardRefundSettlementException('refund_allocation_conflict');
            }

            $allocations = $this->captures->lockAllocations($tenantId, $refundId);
            if ($allocations->isNotEmpty()) {
                $restored = $allocations->reduce(fn (string $sum, GiftCardRefundAllocation $allocation): string => bcadd($sum, (string) $allocation->amount, 2), '0.00');
                if (bccomp($restored, $amount, 2) !== 0) {
                    throw new GiftCardRefundSettlementException('refund_allocation_conflict');
                }

                return;
            }
            if ($refund->status !== RefundStatus::PENDING) {
                throw new GiftCardRefundSettlementException('refund_allocation_conflict');
            }

            $redemptions = $this->captures->queryForTenant($tenantId)->where('order_id', $orderId)
                ->where('currency_id', $refund->currency_id)->orderBy('id')->lockForUpdate()->get();
            $remaining = $amount;
            foreach ($redemptions as $redemption) {
                if (bccomp($remaining, '0', 2) === 0) {
                    break;
                }
                $available = bcsub((string) $redemption->amount_used, (string) $redemption->restored_amount, 2);
                if (bccomp($available, '0', 2) <= 0) {
                    continue;
                }
                $creditAmount = bccomp($remaining, $available, 2) <= 0 ? $remaining : $available;
                $original = $this->lockCard($redemption);
                $this->assertCaptured($redemption);
                [$destination, $credit] = $this->settleAllocation($original, $redemption, $refund, $creditAmount, (int) $order->user_id);

                $this->captures->recordAllocation($tenantId, [
                    'refund_id' => $refund->id,
                    'order_gift_card_redemption_id' => $redemption->id,
                    'credit_transaction_id' => $credit->id,
                    'currency_id' => $refund->currency_id,
                    'amount' => $creditAmount,
                ]);
                $this->recordProjection($redemption, $destination, $creditAmount);
                $remaining = bcsub($remaining, $creditAmount, 2);
            }
            if (bccomp($remaining, '0', 2) !== 0) {
                throw new GiftCardRefundSettlementException('refund_allocation_conflict');
            }
        }, 3);
    }

    /** @return array{GiftCard, GiftCardTransaction} */
    private function settleAllocation(GiftCard $original, OrderGiftCardRedemption $redemption, Refund $refund, string $amount, int $userId): array
    {
        if ($original->legacy_quarantined_at !== null || $original->lifecycle_status === GiftCardStatus::SUSPENDED
            || app(GiftCardPurchaseService::class)->financeReviewOpen($original)) {
            throw new GiftCardRefundSettlementException('refund_card_unavailable');
        }

        if ($this->canCreditOriginal($original) && ($original->owner_user_id === null || (int) $original->owner_user_id === $userId)) {
            return [$original, $this->creditOriginal($original, $redemption, $amount, "refund:{$refund->id}:{$redemption->id}", $refund)];
        }
        if ($userId <= 0 || ! $this->cards->customerExists((int) $refund->tenant_id, $userId)) {
            throw new GiftCardRefundSettlementException('refund_card_unavailable');
        }

        $replacement = $this->issuance->issueReplacement($original, $amount, (int) $refund->id, (int) $redemption->id, $userId);
        $credit = $this->entries->queryForTenant((int) $original->tenant_id)->where('gift_card_id', $replacement->id)
            ->where('source_event_key', "replacement:{$refund->id}:{$redemption->id}")->firstOrFail();

        return [$replacement, $credit];
    }

    private function creditOriginal(GiftCard $card, OrderGiftCardRedemption $redemption, string $amount, string $source, ?Refund $refund = null): GiftCardTransaction
    {
        return $this->ledger->append($card, GiftCardTransactionType::RESTORATION_CREDIT, $amount, 'restore:'.$source, $source,
            ['redemption_id' => $redemption->id], reference: $refund ?? $redemption, reverses: $redemption->gift_card_transaction_id);
    }

    private function recordProjection(OrderGiftCardRedemption $redemption, GiftCard $destination, string $amount): void
    {
        $this->captures->updateRestoredAmount($redemption, bcadd((string) $redemption->restored_amount, $amount, 2));
        DB::afterCommit(fn () => GiftCardValueRestored::dispatch((int) $destination->tenant_id, (string) $destination->public_id,
            $amount, ['redemption_id' => $redemption->id]));
    }

    private function assertHeadroom(OrderGiftCardRedemption $redemption, string $amount): void
    {
        $remaining = bcsub((string) $redemption->amount_used, (string) $redemption->restored_amount, 2);
        if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $remaining, 2) > 0) {
            throw ValidationException::withMessages(['amount' => __('giftcard::app.invalid_restoration')]);
        }
    }

    private function lockCard(OrderGiftCardRedemption $redemption): GiftCard
    {
        $card = $this->cards->queryForTenant((int) $redemption->tenant_id)->whereKey($redemption->gift_card_id)->lockForUpdate()->first();
        if ($card === null || (int) $card->currency_id !== (int) $redemption->currency_id) {
            throw new GiftCardRefundSettlementException('refund_allocation_conflict');
        }

        return $card;
    }

    private function assertCaptured(OrderGiftCardRedemption $redemption): void
    {
        $transaction = $this->entries->queryForTenant((int) $redemption->tenant_id)->whereKey($redemption->gift_card_transaction_id)->first();
        if ($transaction === null || $transaction->entry_type !== GiftCardTransactionType::REDEMPTION_DEBIT
            || (int) $transaction->currency_id !== (int) $redemption->currency_id
            || (int) $transaction->gift_card_id !== (int) $redemption->gift_card_id
            || bccomp((string) $transaction->amount, '-'.(string) $redemption->amount_used, 2) !== 0) {
            throw new GiftCardRefundSettlementException('refund_allocation_conflict');
        }
    }

    private function canCreditOriginal(GiftCard $card): bool
    {
        return $card->legacy_quarantined_at === null
            && in_array($card->lifecycle_status, [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED], true)
            && ($card->expires_at === null || $card->expires_at->isFuture());
    }
}
