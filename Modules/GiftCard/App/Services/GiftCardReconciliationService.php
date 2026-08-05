<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;

/**
 * Compares the four independent views of a card's money and reports every card
 * where they disagree:
 *
 *   1. cached balance  (gift_cards.current_balance)
 *   2. ledger balance  (sum of signed gift_card_transactions.amount)
 *   3. active reservations (must never exceed the cached balance)
 *   4. order redemptions (net allocation must match the redemption/restoration ledger)
 *
 * Differences target zero; anything reported here is a financial defect.
 */
final class GiftCardReconciliationService
{
    public function __construct(private GiftCardRepositoryInterface $cards) {}

    /**
     * @return Collection<int,array<string,mixed>> One row per mismatched card.
     */
    public function forTenant(int $tenantId): Collection
    {
        return $this->cards->queryForTenant($tenantId)
            ->withSum('transactions as ledger_balance', 'amount')
            ->withSum(['reservations as active_reserved' => fn ($query) => $query->where('status', GiftCardReservationStatus::ACTIVE->value)], 'amount')
            ->withSum(['transactions as redeemed_ledger' => fn ($query) => $query->where('entry_type', GiftCardTransactionType::REDEMPTION_DEBIT->value)], 'amount')
            ->withSum(['transactions as restored_ledger' => fn ($query) => $query->where('entry_type', GiftCardTransactionType::RESTORATION_CREDIT->value)], 'amount')
            ->withSum('redemptions as redeemed_allocated', 'amount_used')
            ->withSum('redemptions as restored_allocated', 'restored_amount')
            ->get()
            ->map(fn ($card): array => $this->describe($card))
            ->filter(fn (array $row): bool => $row['differences'] !== [])
            ->values();
    }

    /** @return array<string,mixed> */
    private function describe(object $card): array
    {
        $cached = $this->money($card->current_balance);
        $ledger = $this->money($card->ledger_balance);
        $reserved = $this->money($card->active_reserved);
        $redeemedLedger = $this->magnitude($this->money($card->redeemed_ledger));
        $restoredLedger = $this->money($card->restored_ledger);
        $redeemedAllocated = $this->money($card->redeemed_allocated);
        $restoredAllocated = $this->money($card->restored_allocated);

        $differences = [];
        if (bccomp($cached, $ledger, 2) !== 0) {
            $differences[] = 'cached_balance_diverges_from_ledger';
        }
        if (bccomp($reserved, $cached, 2) > 0) {
            $differences[] = 'active_reservations_exceed_balance';
        }
        if (bccomp($redeemedLedger, $redeemedAllocated, 2) !== 0) {
            $differences[] = 'redemption_ledger_diverges_from_order_allocation';
        }
        if (bccomp($restoredLedger, $restoredAllocated, 2) !== 0) {
            $differences[] = 'restoration_ledger_diverges_from_order_allocation';
        }

        return [
            'public_id' => $card->public_id,
            'masked_code' => $card->masked_code,
            'currency_id' => (int) $card->currency_id,
            'cached_balance' => $cached,
            'ledger_balance' => $ledger,
            'active_reserved' => $reserved,
            'redeemed_ledger' => $redeemedLedger,
            'redeemed_allocated' => $redeemedAllocated,
            'restored_ledger' => $restoredLedger,
            'restored_allocated' => $restoredAllocated,
            'differences' => $differences,
        ];
    }

    private function money(mixed $amount): string
    {
        return bcadd((string) ($amount ?? '0'), '0', 2);
    }

    /** Ledger debits are stored signed; allocations are stored positive. */
    private function magnitude(string $amount): string
    {
        return bccomp($amount, '0.00', 2) < 0 ? bcmul($amount, '-1', 2) : $amount;
    }
}
