<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Repositories\GiftCardEvidenceRepository;
use Modules\GiftCard\App\Repositories\GiftCardOperationsRepository;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;

final readonly class GiftCardReconciliationService
{
    public function __construct(
        private GiftCardRepositoryInterface $cards,
        private GiftCardOperationsRepository $repository,
        private GiftCardEvidenceRepository $evidence,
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
        foreach ($this->cardsWithTotals($tenantId)->lazyById(200) as $card) {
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
        $transactions = $this->repository->source('gift_card_transactions', $tenantId)->where('gift_card_id', $card->id);
        foreach ($transactions->lazyById(300) as $row) {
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
                $redemption = $this->repository->source('order_gift_card_redemptions', $tenantId)
                    ->where('gift_card_transaction_id', $row->id)->first();
                $target = bcmul($delta, '-1', 2);
                $actual = $this->money($redemption?->amount_used);
                if ($redemption === null || (int) $redemption->gift_card_id !== (int) $card->id
                    || (int) $redemption->currency_id !== (int) $card->currency_id || bccomp($target, $actual, 2) !== 0) {
                    yield $this->finding('redemption_transaction_link_mismatch', $subject, $target, $actual, $reference);
                }
            }
            $previous = $after;
        }

        foreach ($this->repository->source('order_gift_card_redemptions', $tenantId)->where('gift_card_id', $card->id)->lazyById() as $redemption) {
            $reference = $references + ['order_id' => (int) $redemption->order_id, 'redemption_id' => (int) $redemption->id];
            $debit = (clone $transactions)->where('id', $redemption->gift_card_transaction_id)
                ->where('entry_type', GiftCardTransactionType::REDEMPTION_DEBIT->value)->first(['id', 'currency_id', 'amount']);
            if ($debit === null || (int) $debit->currency_id !== (int) $redemption->currency_id) {
                yield $this->finding('redemption_without_matching_debit', 'redemption:'.$redemption->id, $this->money($redemption->amount_used), null, $reference);
            }
            if (bccomp($this->money($redemption->restored_amount), $this->money($redemption->amount_used), 2) > 0) {
                yield $this->finding('restoration_exceeds_redemption', 'redemption:'.$redemption->id, $this->money($redemption->amount_used),
                    $this->money($redemption->restored_amount), $reference);
            }
            $orderExists = $this->repository->source('orders', $tenantId)->where('id', $redemption->order_id)
                ->where('currency_id', $redemption->currency_id)->exists();
            if (! $orderExists) {
                yield $this->finding('redemption_order_scope_mismatch', 'redemption:'.$redemption->id, null, null, $reference);
            }
        }
    }

    private function reservationObservations(int $tenantId, GiftCard $card, array $references): iterable
    {
        $reservations = $this->repository->source('gift_card_reservations', $tenantId)->where('gift_card_id', $card->id)
            ->whereIn('status', [GiftCardReservationStatus::ACTIVE->value, GiftCardReservationStatus::CONSUMED->value]);
        foreach ($reservations->lazyById() as $reservation) {
            $subject = 'reservation:'.$reservation->id;
            $reference = $references + ['order_id' => $reservation->order_id, 'reservation_id' => (int) $reservation->id];
            if ((int) $reservation->currency_id !== (int) $card->currency_id) {
                yield $this->finding('reservation_currency_mismatch', $subject, null, null, $reference);
            }
            if (bccomp($this->money($reservation->amount), '0.00', 2) <= 0) {
                yield $this->finding('reservation_amount_invalid', $subject, null, $this->money($reservation->amount), $reference);
            }
            if ((int) $reservation->status === GiftCardReservationStatus::CONSUMED->value) {
                $matches = $this->repository->source('order_gift_card_redemptions', $tenantId)->where('gift_card_id', $card->id)
                    ->where('gift_card_transaction_id', $reservation->consumption_transaction_id)
                    ->where('order_id', $reservation->order_id)->where('currency_id', $reservation->currency_id)
                    ->where('amount_used', $reservation->amount)->exists();
                if (! $matches) {
                    yield $this->finding('consumed_reservation_redemption_mismatch', $subject, $this->money($reservation->amount), null, $reference);
                }

                continue;
            }
            if ($reservation->expires_at > now()->subMinutes(10)->toDateTimeString()) {
                continue;
            }
            if ($reservation->order_id !== null && $this->handoff->hasForOrder($tenantId, (int) $reservation->order_id)) {
                continue;
            }
            yield $this->finding('reservation_expired_but_active', $subject, '0.00', $this->money($reservation->amount), $reference);
        }
    }

    private function cardSummaries(int $tenantId): iterable
    {
        foreach ($this->cardsWithTotals($tenantId)->lazyById(200) as $card) {
            yield $this->describe($card);
        }
    }

    private function cardsWithTotals(int $tenantId): Builder
    {
        return $this->cards->queryForTenant($tenantId)->whereNull('legacy_quarantined_at')
            ->select('gift_cards.id', 'gift_cards.public_id', 'gift_cards.currency_id', 'gift_cards.current_balance',
                'gift_cards.code_prefix', 'gift_cards.code_last_four', 'gift_cards.lifecycle_status')
            ->withSum(['transactions as ledger_balance' => fn ($query) => $query->where('gift_card_transactions.tenant_id', $tenantId)], 'amount')
            ->withSum(['reservations as active_reserved' => fn ($query) => $query->where('gift_card_reservations.tenant_id', $tenantId)
                ->where('status', GiftCardReservationStatus::ACTIVE->value)], 'amount')
            ->withSum(['transactions as redeemed_ledger' => fn ($query) => $query->where('gift_card_transactions.tenant_id', $tenantId)
                ->where('entry_type', GiftCardTransactionType::REDEMPTION_DEBIT->value)], 'amount')
            ->withSum(['transactions as restored_ledger' => fn ($query) => $query->where('gift_card_transactions.tenant_id', $tenantId)
                ->where('entry_type', GiftCardTransactionType::RESTORATION_CREDIT->value)
                ->where(fn ($source) => $source->whereNull('source_event_key')->orWhere('source_event_key', 'not like', 'replacement:%'))], 'amount')
            ->withSum(['redemptions as redeemed_allocated' => fn ($query) => $query->where('order_gift_card_redemptions.tenant_id', $tenantId)], 'amount_used')
            ->withSum(['redemptions as restored_allocated' => fn ($query) => $query->where('order_gift_card_redemptions.tenant_id', $tenantId)], 'restored_amount')
            ->selectSub(
                DB::table('gift_card_refund_allocations as a')->where('a.tenant_id', $tenantId)
                    ->join('order_gift_card_redemptions as r', fn ($join) => $join->on('r.id', '=', 'a.order_gift_card_redemption_id')
                        ->on('r.tenant_id', '=', 'a.tenant_id'))
                    ->join('gift_card_transactions as t', fn ($join) => $join->on('t.id', '=', 'a.credit_transaction_id')
                        ->on('t.tenant_id', '=', 'a.tenant_id'))
                    ->whereColumn('r.gift_card_id', 'gift_cards.id')
                    ->where('t.source_event_key', 'like', 'replacement:%')
                    ->selectRaw('SUM(a.amount)'),
                'replacement_restored',
            );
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
