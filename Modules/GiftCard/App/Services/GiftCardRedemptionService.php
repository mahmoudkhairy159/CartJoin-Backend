<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Events\GiftCardReservationConsumed;
use Modules\GiftCard\App\Exceptions\GiftCardCaptureException;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;

final class GiftCardRedemptionService
{
    public function __construct(
        private GiftCardReservationRepositoryInterface $reservations,
        private GiftCardLedgerService $ledger,
        private GiftCardRepositoryInterface $cards,
        private GiftCardValidationService $validation,
        private OrderGiftCardRedemptionRepositoryInterface $captures,
        private OrderFulfillmentRepositoryInterface $orders,
    ) {}

    public function consume(int $tenantId, int $reservationId, string $sourceEventKey): OrderGiftCardRedemption
    {
        return DB::transaction(function () use ($tenantId, $reservationId, $sourceEventKey): OrderGiftCardRedemption {
            $snapshot = $this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->firstOrFail();
            if ($snapshot->order_id === null) {
                throw new GiftCardCaptureException('reservation_without_order');
            }
            $order = $this->orders->lockOrder($tenantId, (int) $snapshot->order_id);
            // Match card-wide expiry and reserve: purchase -> card -> reservation.
            // The initial reservation read identifies locks but grants no authority.
            $card = $this->cards->queryForTenant($tenantId)->whereKey($snapshot->gift_card_id)->lockForUpdate()->firstOrFail();
            $r = $this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->lockForUpdate()->firstOrFail();
            if ($r->order_id !== $snapshot->order_id || (int) $r->gift_card_id !== (int) $card->id) {
                throw new GiftCardCaptureException('reservation_not_active');
            }
            $r->setRelation('giftCard', $card);
            if ($r->status === GiftCardReservationStatus::CONSUMED) {
                return $this->captures->captureForHold($r, (int) $r->consumption_transaction_id)
                    ?? throw new GiftCardCaptureException('capture_amount_mismatch');
            }
            if ($r->status !== GiftCardReservationStatus::ACTIVE) {
                throw new GiftCardCaptureException('reservation_not_active');
            }
            if ($r->expires_at && ! $r->expires_at->isFuture()) {
                throw new GiftCardCaptureException('reservation_expired');
            }
            $userId = $order->user_id === null ? null : (int) $order->user_id;
            if ((int) $r->currency_id !== (int) $order->currency_id
                || ! $this->validation->isSpendable($card, (int) $order->currency_id, $userId)) {
                throw new GiftCardCaptureException('unusable');
            }
            if (bccomp((string) $r->amount, '0.00', 2) <= 0 || bccomp((string) $card->current_balance, (string) $r->amount, 2) < 0) {
                throw new GiftCardCaptureException('insufficient_balance');
            }

            $tx = $this->ledger->append($r->giftCard, GiftCardTransactionType::REDEMPTION_DEBIT, '-'.ltrim((string) $r->amount, '-'), 'consume:'.$sourceEventKey, $sourceEventKey, reference: $order);
            $redemption = $this->captures->captureForHold($r, (int) $tx->id)
                ?? $this->captures->recordCapture($r, (int) $tx->id);
            $this->reservations->updateHold($r, ['status' => GiftCardReservationStatus::CONSUMED->value, 'consumption_transaction_id' => $tx->id, 'consumed_at' => now()]);
            DB::afterCommit(fn () => GiftCardReservationConsumed::dispatch($tenantId, (string) $card->public_id, (string) $r->amount, ['reservation_id' => $r->id, 'redemption_id' => $redemption->id]));

            return $redemption;
        }, 3);
    }
}
