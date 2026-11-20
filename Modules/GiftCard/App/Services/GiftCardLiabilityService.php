<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use App\Support\ApiPagination;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Models\GiftCard;

/**
 * Tenant financial liability, split by currency.
 *
 * Outstanding liability is the balance the tenant may still be asked to honour,
 * so only active/depleted/suspended cards count. Expired and cancelled value has
 * already been written off through the ledger and is reported separately as
 * breakage rather than silently inflating the obligation.
 */
final class GiftCardLiabilityService
{
    /** Card states whose remaining balance is still a live obligation. */
    private const OUTSTANDING = [GiftCardStatus::ACTIVE, GiftCardStatus::DEPLETED, GiftCardStatus::SUSPENDED];

    public function __construct(
        private GiftCardRepositoryInterface $cards,
        private GiftCardReservationRepositoryInterface $reservations,
        private GiftCardTransactionRepositoryInterface $transactions,
    ) {}

    /**
     * @return Collection<int,array<string,mixed>> One row per currency.
     */
    public function forTenant(int $tenantId): Collection
    {
        $cards = $this->cardTotals($tenantId);
        $reserved = $this->reservedTotals($tenantId);
        $movements = $this->movementTotals($tenantId);
        $aging = $this->agingTotals($tenantId);

        return collect(array_keys($cards))
            ->merge(array_keys($reserved))
            ->merge(array_keys($movements))
            ->map(static fn ($currencyId): int => (int) $currencyId)
            ->unique()
            ->sort()
            ->values()
            ->map(function (int $currencyId) use ($cards, $reserved, $movements, $aging): array {
                $outstanding = (string) ($cards[$currencyId]['outstanding'] ?? '0.00');
                $held = (string) ($reserved[$currencyId] ?? '0.00');

                return [
                    'currency_id' => $currencyId,
                    'cards' => (int) ($cards[$currencyId]['cards'] ?? 0),
                    'issued' => bcadd(
                        $movements[$currencyId][GiftCardTransactionType::ACTIVATION_CREDIT->value] ?? '0.00',
                        $movements[$currencyId][GiftCardTransactionType::COMPENSATORY_CREDIT->value] ?? '0.00',
                        2,
                    ),
                    'adjustment_credits' => $movements[$currencyId][GiftCardTransactionType::ADJUSTMENT_CREDIT->value] ?? '0.00',
                    'adjustment_debits' => $this->magnitude($movements[$currencyId][GiftCardTransactionType::ADJUSTMENT_DEBIT->value] ?? '0.00'),
                    'outstanding' => $outstanding,
                    'reserved' => $held,
                    'available' => bcsub($outstanding, $held, 2),
                    'redeemed' => $this->magnitude($movements[$currencyId][GiftCardTransactionType::REDEMPTION_DEBIT->value] ?? '0.00'),
                    'restored' => $this->magnitude($movements[$currencyId][GiftCardTransactionType::RESTORATION_CREDIT->value] ?? '0.00'),
                    'expired' => $this->magnitude($movements[$currencyId][GiftCardTransactionType::EXPIRY_DEBIT->value] ?? '0.00'),
                    'cancelled' => $this->magnitude($movements[$currencyId][GiftCardTransactionType::CANCELLATION_DEBIT->value] ?? '0.00'),
                    'aging' => $aging[$currencyId] ?? self::emptyAging(),
                ];
            });
    }

    public function dailyRollForward(int $tenantId, CarbonInterface $asOf): array
    {
        $end = $asOf->avoidMutation()->utc()->startOfDay();
        $start = $end->copy()->subDay();
        $rows = $this->transactions->queryForTenant($tenantId)
            ->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('gift_cards as card')
                ->where('card.tenant_id', $tenantId)->whereColumn('card.id', 'gift_card_transactions.gift_card_id')
                ->whereNull('card.legacy_quarantined_at'))
            ->whereRaw('COALESCE(effective_at, created_at) < ?', [$end])
            ->selectRaw('currency_id, entry_type, SUM(amount) AS closing')
            ->selectRaw('SUM(CASE WHEN COALESCE(effective_at, created_at) < ? THEN amount ELSE 0 END) AS opening', [$start])
            ->groupBy('currency_id', 'entry_type')
            ->get()->groupBy('currency_id');
        $daily = $rows->map(function (Collection $currencyRows, $currency): array {
            $opening = '0.00';
            $closing = '0.00';
            $movements = [];
            foreach ($currencyRows as $row) {
                $entry = GiftCardTransactionType::tryFrom((int) $row->entry_type);
                $opening = bcadd($opening, $this->money($row->opening), 2);
                $closing = bcadd($closing, $this->money($row->closing), 2);
                $movements[$entry?->key() ?? 'legacy_unclassified'] = bcsub($this->money($row->closing), $this->money($row->opening), 2);
            }

            return [
                'currency_id' => (int) $currency,
                'opening' => $opening,
                'closing' => $closing,
                'net_movement' => bcsub($closing, $opening, 2),
                'movements' => $movements,
            ];
        })->values();

        return [
            'period_start' => $start->toISOString(),
            'period_end' => $end->toISOString(),
            'currencies' => $daily->all(),
            'current' => $this->forTenant($tenantId)->all(),
        ];
    }

    /**
     * Cross-tenant aggregate for the platform overview. Masked by design: counts
     * and money only, never card-level identity.
     */
    public function overview(?int $tenantId, int $perPage): array
    {
        $cards = GiftCard::query()
            ->whereNull('legacy_quarantined_at')
            ->whereIn('lifecycle_status', self::outstandingValues());
        if ($tenantId !== null) {
            $cards->where('tenant_id', $tenantId);
        }

        $totals = (clone $cards)->toBase()
            ->selectRaw('COUNT(*) cards, COUNT(DISTINCT tenant_id) tenants, COUNT(DISTINCT currency_id) currencies')
            ->first();
        $page = $cards->toBase()
            ->selectRaw('tenant_id, currency_id, COUNT(*) cards, SUM(current_balance) liability')
            ->groupBy('tenant_id', 'currency_id')
            ->orderBy('tenant_id')
            ->orderBy('currency_id')
            ->paginate($perPage);

        return [
            'rows' => $page->getCollection()->map(fn ($row): array => [
                'tenant_id' => (int) $row->tenant_id,
                'currency_id' => (int) $row->currency_id,
                'cards' => (int) $row->cards,
                'liability' => $this->money($row->liability),
            ]),
            'pagination' => ApiPagination::metadata($page),
            'summary' => ['cards' => (int) $totals->cards, 'tenants' => (int) $totals->tenants, 'currencies' => (int) $totals->currencies],
        ];
    }

    /** @return array<int,array{cards:int,outstanding:string}> */
    private function cardTotals(int $tenantId): array
    {
        return $this->cards->queryForTenant($tenantId)
            ->whereNull('legacy_quarantined_at')
            ->selectRaw('currency_id, COUNT(*) cards, SUM(CASE WHEN lifecycle_status IN ('.implode(',', self::outstandingValues()).') THEN current_balance ELSE 0 END) outstanding')
            ->groupBy('currency_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->currency_id => [
                'cards' => (int) $row->cards,
                'outstanding' => $this->money($row->outstanding),
            ]])
            ->all();
    }

    /** @return array<int,string> */
    private function reservedTotals(int $tenantId): array
    {
        return $this->reservations->queryForTenant($tenantId)
            ->where('status', GiftCardReservationStatus::ACTIVE->value)
            ->selectRaw('currency_id, SUM(amount) reserved')
            ->groupBy('currency_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->currency_id => $this->money($row->reserved)])
            ->all();
    }

    /** @return array<int,array<int,string>> Signed ledger totals keyed by currency then entry type. */
    private function movementTotals(int $tenantId): array
    {
        $totals = [];
        $this->transactions->queryForTenant($tenantId)
            ->selectRaw('currency_id, entry_type, SUM(amount) total')
            ->groupBy('currency_id', 'entry_type')
            ->get()
            ->each(function ($row) use (&$totals): void {
                $totals[(int) $row->currency_id][$row->entry_type->value] = $this->money($row->total);
            });

        return $totals;
    }

    /**
     * Outstanding balance bucketed by card age, so finance can see how much of the
     * liability is stale enough to be a breakage candidate.
     *
     * @return array<int,array<string,string>>
     */
    private function agingTotals(int $tenantId): array
    {
        $buckets = ['0_30' => [null, 30], '31_90' => [30, 90], '91_365' => [90, 365], 'over_365' => [365, null]];
        $aging = [];

        foreach ($buckets as $label => [$olderThanDays, $withinDays]) {
            $query = $this->cards->queryForTenant($tenantId)
                ->whereNull('legacy_quarantined_at')
                ->whereIn('lifecycle_status', self::outstandingValues());
            if ($olderThanDays !== null) {
                $query->where('created_at', '<', now()->subDays($olderThanDays));
            }
            if ($withinDays !== null) {
                $query->where('created_at', '>=', now()->subDays($withinDays));
            }

            $query->selectRaw('currency_id, SUM(current_balance) total')
                ->groupBy('currency_id')
                ->get()
                ->each(function ($row) use (&$aging, $label): void {
                    $currencyId = (int) $row->currency_id;
                    $aging[$currencyId] ??= self::emptyAging();
                    $aging[$currencyId][$label] = $this->money($row->total);
                });
        }

        return $aging;
    }

    /** @return array<string,string> */
    private static function emptyAging(): array
    {
        return ['0_30' => '0.00', '31_90' => '0.00', '91_365' => '0.00', 'over_365' => '0.00'];
    }

    /** @return array<int,int> */
    private static function outstandingValues(): array
    {
        return array_map(static fn (GiftCardStatus $status): int => $status->value, self::OUTSTANDING);
    }

    /** Normalise a raw SQL aggregate into a 2-decimal bcmath string. */
    private function money(mixed $amount): string
    {
        return bcadd((string) ($amount ?? '0'), '0', 2);
    }

    /** Ledger debits are stored signed; reports present magnitudes. */
    private function magnitude(string $amount): string
    {
        return bccomp($amount, '0.00', 2) < 0 ? bcmul($amount, '-1', 2) : $this->money($amount);
    }
}
