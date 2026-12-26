<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\GiftCardEvidenceRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;

final readonly class GiftCardReconciliationService
{
    public function __construct(
        private GiftCardRepositoryInterface $cards,
        private GiftCardEvidenceRepositoryInterface $evidence,
        private PhysicalHandoffReadInterface $handoff,
    ) {}

    public function countCards(int $tenantId): int
    {
        return $this->cards->queryForTenant($tenantId)->whereNull('legacy_quarantined_at')->count();
    }

    /** Legacy per-card projection retained for older consumers of the service contract. */
    public function forTenant(int $tenantId): Collection
    {
        return collect($this->cardSummaries($tenantId))->filter(fn (array $row): bool => $row['differences'] !== [])->values();
    }

    public function observations(int $tenantId): iterable
    {
        foreach ($this->evidence->cardsWithTotals($tenantId)->lazyById(200) as $card) {
            $summary = $this->describe($card);
            $references = [
                'card_public_id' => $card->public_id,
                'currency_id' => (int) $card->currency_id,
            ];
            $pairs = [
                'cached_balance_diverges_from_ledger' => [$summary['ledger_balance'], $summary['cached_balance']],
                'active_reservations_exceed_balance' => [$summary['cached_balance'], $summary['active_reserved']],
                'redemption_ledger_diverges_from_order_allocation' => [$summary['redeemed_allocated'], $summary['redeemed_ledger']],
                'restoration_ledger_diverges_from_order_allocation' => [$summary['restored_allocated'], $summary['restored_ledger']],
                'terminal_card_has_balance' => ['0.00', $summary['cached_balance']],
            ];
            foreach ($summary['differences'] as $rule) {
                [$expected, $actual] = $pairs[$rule];
                yield $this->finding($rule, 'card:'.$card->id, $expected, $actual, $references + ['legacy' => $summary]);
            }

            yield from $this->journalObservations($tenantId, $card, $references);
            yield from $this->reservationObservations($tenantId, $card, $references);
        }

        yield from $this->evidence->observations($tenantId);
    }

    private function journalObservations(int $tenantId, GiftCard $card, array $references): iterable
    {
        $previous = '0.00';
        $creditTypes = [
            GiftCardTransactionType::ACTIVATION_CREDIT->value,
            GiftCardTransactionType::COMPENSATORY_CREDIT->value,
            GiftCardTransactionType::RESTORATION_CREDIT->value,
            GiftCardTransactionType::ADJUSTMENT_CREDIT->value,
        ];
        $debitTypes = [
            GiftCardTransactionType::REDEMPTION_DEBIT->value,
            GiftCardTransactionType::ADJUSTMENT_DEBIT->value,
            GiftCardTransactionType::EXPIRY_DEBIT->value,
            GiftCardTransactionType::CANCELLATION_DEBIT->value,
        ];
        foreach ($this->evidence->journal($tenantId, (int) $card->id) as $row) {
            $subject = 'transaction:'.$row->id;
            $reference = $references + ['transaction_id' => (int) $row->id];
            $before = $row->balance_before === null ? null : $this->money($row->balance_before);
            $after = $this->money($row->balance_after);
            $delta = $this->money($row->amount);
            $expected = bcadd($previous, $delta, 2);
            if ((int) $row->currency_id !== (int) $card->currency_id) {
                yield $this->finding('ledger_currency_mismatch', $subject, null, null, $reference);
            }
            if ($before === null || bccomp($before, $previous, 2) !== 0 || bccomp($after, $expected, 2) !== 0 || bccomp($after, '0', 2) < 0) {
                yield $this->finding('ledger_journal_discontinuity', $subject, $expected, $after, $reference);
            }
            $sign = bccomp($delta, '0', 2);
            if ((in_array((int) $row->entry_type, $creditTypes, true) && $sign <= 0)
                || (in_array((int) $row->entry_type, $debitTypes, true) && $sign >= 0)) {
                yield $this->finding('ledger_entry_sign_mismatch', $subject, null, $delta, $reference);
            }
            if ($row->actor_id === null && in_array((int) $row->entry_type, [
                GiftCardTransactionType::ADJUSTMENT_CREDIT->value,
                GiftCardTransactionType::ADJUSTMENT_DEBIT->value,
            ], true)) {
                yield $this->finding('ledger_staff_actor_missing', $subject, null, $delta, $reference);
            }
            if ((int) $row->entry_type === GiftCardTransactionType::REDEMPTION_DEBIT->value) {
                $target = bcmul($delta, '-1', 2);
                $actual = $this->money($row->amount_used);
                if ((int) $row->redeemed_card_id !== (int) $card->id
                    || (int) $row->redeemed_currency_id !== (int) $card->currency_id || bccomp($target, $actual, 2) !== 0) {
                    yield $this->finding('redemption_transaction_link_mismatch', $subject, $target, $actual, $reference);
                }
            }
            $previous = $after;
        }

        foreach ($this->evidence->redemptions($tenantId, (int) $card->id) as $redemption) {
            $reference = $references + ['order_id' => (int) $redemption->order_id, 'redemption_id' => (int) $redemption->id];
            if ($redemption->debit_id === null || (int) $redemption->debit_currency_id !== (int) $redemption->currency_id) {
                yield $this->finding('redemption_without_matching_debit', 'redemption:'.$redemption->id, $this->money($redemption->amount_used), null, $reference);
            }
            if (bccomp($this->money($redemption->restored_amount), $this->money($redemption->amount_used), 2) > 0) {
                yield $this->finding('restoration_exceeds_redemption', 'redemption:'.$redemption->id, $this->money($redemption->amount_used),
                    $this->money($redemption->restored_amount), $reference);
            }
            if ($redemption->matched_order_id === null || (string) $redemption->order_currency_id !== (string) $redemption->currency_id) {
                yield $this->finding('redemption_order_scope_mismatch', 'redemption:'.$redemption->id, null, null, $reference);
            }
        }
    }

    private function reservationObservations(int $tenantId, GiftCard $card, array $references): iterable
    {
        foreach ($this->evidence->reservations($tenantId, (int) $card->id)->chunk(300) as $batch) {
            $cutoff = now()->subMinutes(10)->toDateTimeString();
            $orders = $batch->filter(fn ($hold) => (int) $hold->status === GiftCardReservationStatus::ACTIVE->value
                && $hold->order_id !== null && $hold->expires_at <= $cutoff)->pluck('order_id')->unique()->values()->all();
            $retained = $orders === [] ? [] : array_flip($this->handoff->ordersWithHandoff($tenantId, $orders));
            yield from $this->checkReservations($batch, $card, $references, $cutoff, $retained);
        }
    }

    private function checkReservations(iterable $batch, GiftCard $card, array $references, string $cutoff, array $retained): iterable
    {
        foreach ($batch as $reservation) {
            $subject = 'reservation:'.$reservation->id;
            $reference = $references + ['order_id' => $reservation->order_id, 'reservation_id' => (int) $reservation->id];
            if ((int) $reservation->currency_id !== (int) $card->currency_id) {
                yield $this->finding('reservation_currency_mismatch', $subject, null, null, $reference);
            }
            if (bccomp($this->money($reservation->amount), '0.00', 2) <= 0) {
                yield $this->finding('reservation_amount_invalid', $subject, null, $this->money($reservation->amount), $reference);
            }
            if ((int) $reservation->status === GiftCardReservationStatus::CONSUMED->value) {
                if ($reservation->redemption_id === null
                    || (string) $reservation->debit_id !== (string) $reservation->consumption_transaction_id) {
                    yield $this->finding('consumed_reservation_redemption_mismatch', $subject, $this->money($reservation->amount), null, $reference);
                }

                continue;
            }
            if ($reservation->expires_at > $cutoff || isset($retained[$reservation->order_id])) {
                continue;
            }
            yield $this->finding('reservation_expired_but_active', $subject, '0.00', $this->money($reservation->amount), $reference);
        }
    }

    private function cardSummaries(int $tenantId): iterable
    {
        foreach ($this->evidence->cardsWithTotals($tenantId)->lazyById(200) as $card) {
            yield $this->describe($card);
        }
    }

    private function describe(GiftCard $card): array
    {
        $cached = $this->money($card->current_balance);
        $ledger = $this->money($card->ledger_balance);
        $reserved = $this->money($card->active_reserved);
        $redeemedLedger = bcmul($this->money($card->redeemed_ledger), '-1', 2);
        $restoredLedger = bcadd($this->money($card->restored_ledger), $this->money($card->replacement_restored), 2);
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
        if (in_array($card->lifecycle_status, [GiftCardStatus::CANCELLED, GiftCardStatus::EXPIRED], true) && bccomp($cached, '0.00', 2) !== 0) {
            $differences[] = 'terminal_card_has_balance';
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

    private function money(mixed $value): string
    {
        return bcadd((string) ($value ?? '0'), '0', 2);
    }

    private function finding(string $rule, string $subject, ?string $expected, ?string $actual, array $evidence): array
    {
        return compact('rule', 'subject', 'expected', 'actual', 'evidence');
    }
}
