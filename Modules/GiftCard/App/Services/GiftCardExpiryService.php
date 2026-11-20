<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;

/**
 * Moves cards past their policy expiry deadline into the terminal expired state.
 *
 * Expiry is opt-in: a card only carries `expires_at` when the tenant's policy set
 * `expiry_days` at issue time, so tenants without an approved expiry rule are
 * never touched. Remaining value is written off with a compensating EXPIRY_DEBIT
 * so the ledger stays the single source of truth for liability.
 */
final class GiftCardExpiryService
{
    public function __construct(
        private GiftCardRepositoryInterface $cards,
        private GiftCardReservationRepositoryInterface $reservations,
        private GiftCardLedgerService $ledger,
        private GiftCardStateService $states,
        private GiftCardReservationService $reservationService,
    ) {}

    /**
     * @return int Number of cards moved to expired.
     */
    public function expireDue(int $tenantId, int $limit = 500): int
    {
        $expired = 0;
        $after = 0;
        do {
            $ids = $this->cards->queryForTenant($tenantId)
                ->whereIn('lifecycle_status', [GiftCardStatus::ACTIVE->value, GiftCardStatus::DEPLETED->value, GiftCardStatus::SUSPENDED->value])
                ->whereNotNull('expires_at')->where('expires_at', '<=', now())->where('id', '>', $after)
                ->orderBy('id')->limit(max(1, $limit))->pluck('id');
            foreach ($ids as $id) {
                $after = (int) $id;
                $expired += $this->expire($tenantId, $after) ? 1 : 0;
                if ($expired >= max(1, $limit)) {
                    break 2;
                }
            }
        } while ($ids->isNotEmpty());

        return $expired;
    }

    private function expire(int $tenantId, int $cardId): bool
    {
        return DB::transaction(function () use ($tenantId, $cardId): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            // Retain the store and sorted purchase locks before touching the
            // card or reservations. A partially dispatched parcel is already
            // an obligation even while the whole order is still processing.
            $orderIds = $this->reservations->queryForTenant($tenantId)->where('gift_card_id', $cardId)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)->whereNotNull('order_id')
                ->distinct()->orderBy('order_id')->pluck('order_id');
            foreach ($orderIds as $orderId) {
                app(OrderFulfillmentRepositoryInterface::class)->lockOrder($tenantId, (int) $orderId);
            }
            foreach ($orderIds as $orderId) {
                if (app(PhysicalHandoffReadInterface::class)->hasForOrder($tenantId, (int) $orderId)) {
                    return false;
                }
            }
            $card = GiftCard::query()->where('tenant_id', $tenantId)->whereKey($cardId)->lockForUpdate()->first();
            if ($card === null || $card->expires_at === null || $card->expires_at->isFuture()
                || app(GiftCardPurchaseService::class)->financeReviewOpen($card)) {
                return false;
            }
            if (in_array($this->states->status($card), [GiftCardStatus::EXPIRED, GiftCardStatus::CANCELLED], true)) {
                return false;
            }

            // Release any hold first so the write-off cannot race a live checkout.
            $this->reservations->queryForTenant($tenantId)
                ->where('gift_card_id', $card->id)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)
                ->pluck('id')
                ->each(fn ($reservationId) => $this->reservationService->releaseUnderOrderLocks($tenantId, (int) $reservationId,
                    $orderIds->map(fn ($id) => (int) $id)->all(), true));

            if (bccomp((string) $card->current_balance, '0.00', 2) > 0) {
                $this->ledger->append(
                    $card,
                    GiftCardTransactionType::EXPIRY_DEBIT,
                    '-'.(string) $card->current_balance,
                    'expire:'.$card->public_id.':'.$card->expires_at->timestamp,
                    null,
                    ['expired_at' => now()->toIso8601String()],
                );
            }

            $this->states->transition($card, GiftCardStatus::EXPIRED);
            app(GiftCardDeliveryService::class)->cancelPending($card);

            return true;
        }, 3);
    }
}
