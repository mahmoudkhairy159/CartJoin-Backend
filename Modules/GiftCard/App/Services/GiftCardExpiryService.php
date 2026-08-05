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
        $ids = $this->cards->queryForTenant($tenantId)
            ->whereIn('lifecycle_status', [GiftCardStatus::ACTIVE->value, GiftCardStatus::DEPLETED->value, GiftCardStatus::SUSPENDED->value])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            $expired += $this->expire($tenantId, (int) $id) ? 1 : 0;
        }

        return $expired;
    }

    private function expire(int $tenantId, int $cardId): bool
    {
        return DB::transaction(function () use ($tenantId, $cardId): bool {
            $card = GiftCard::query()->where('tenant_id', $tenantId)->whereKey($cardId)->lockForUpdate()->first();
            if ($card === null || $card->expires_at === null || $card->expires_at->isFuture()) {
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
                ->each(fn ($reservationId) => $this->reservationService->release($tenantId, (int) $reservationId, true));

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

            return true;
        }, 3);
    }
}
