<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Events\GiftCardReservationConsumed;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;

final class GiftCardRedemptionService
{
    public function __construct(private GiftCardReservationRepositoryInterface $reservations, private GiftCardLedgerService $ledger, private GiftCardRepositoryInterface $cards) {}

    public function consume(int $tenantId, int $reservationId, string $sourceEventKey): OrderGiftCardRedemption
    {
        return DB::transaction(function () use ($tenantId, $reservationId, $sourceEventKey): OrderGiftCardRedemption {
            $snapshot = $this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->firstOrFail();
            if ($snapshot->order_id !== null) {
                app(OrderFulfillmentRepositoryInterface::class)->lockOrder($tenantId, (int) $snapshot->order_id);
            }
            // Match card-wide expiry and reserve: purchase -> card -> reservation.
            // The initial reservation read identifies locks but grants no authority.
            $card = $this->cards->queryForTenant($tenantId)->whereKey($snapshot->gift_card_id)->lockForUpdate()->firstOrFail();
            $r = $this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->lockForUpdate()->firstOrFail();
            if ($r->order_id !== $snapshot->order_id || (int) $r->gift_card_id !== (int) $card->id) {
                throw ValidationException::withMessages(['reservation' => __('giftcard::app.reservation_not_active')]);
            }
            $r->setRelation('giftCard', $card);
            if ($r->status === GiftCardReservationStatus::CONSUMED) {
                return OrderGiftCardRedemption::query()->where('tenant_id', $tenantId)->where('gift_card_transaction_id', $r->consumption_transaction_id)->firstOrFail();
            }
            if ($r->status !== GiftCardReservationStatus::ACTIVE) {
                throw ValidationException::withMessages(['reservation' => __('giftcard::app.reservation_not_active')]);
            }
            // A stale quote must not force redemption once the hold has lapsed.
            if ($r->expires_at && $r->expires_at->isPast()) {
                throw ValidationException::withMessages(['reservation' => __('giftcard::app.reservation_expired')]);
            }
            // order_gift_card_redemptions.order_id is NOT NULL — a cart-only hold
            // has nothing to allocate against and must be released, not consumed.
            if ($r->order_id === null) {
                throw ValidationException::withMessages(['reservation' => __('giftcard::app.reservation_without_order')]);
            }

            $tx = $this->ledger->append($r->giftCard, GiftCardTransactionType::REDEMPTION_DEBIT, '-'.ltrim((string) $r->amount, '-'), 'consume:'.$sourceEventKey, $sourceEventKey);
            $redemption = OrderGiftCardRedemption::query()->firstOrCreate(['tenant_id' => $tenantId, 'gift_card_transaction_id' => $tx->id], ['order_id' => $r->order_id, 'gift_card_id' => $r->gift_card_id, 'currency_id' => $r->currency_id, 'amount_used' => $r->amount, 'restored_amount' => '0.00', 'allocation_metadata' => []]);
            $r->update(['status' => GiftCardReservationStatus::CONSUMED->value, 'consumption_transaction_id' => $tx->id, 'consumed_at' => now()]);
            GiftCardReservationConsumed::dispatch($tenantId, (string) $r->giftCard->public_id, (string) $r->amount, ['reservation_id' => $r->id, 'redemption_id' => $redemption->id]);

            return $redemption;
        }, 3);
    }
}
