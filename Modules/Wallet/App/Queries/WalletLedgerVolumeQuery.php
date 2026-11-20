<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Support\Money;

/**
 * Daily credit/debit ledger volume over a trailing window.
 *
 * Direction is split on {@see WalletLedgerEntryType::creditValues()} — the
 * single source of truth for entry direction. The `IN (...)` list is rendered
 * from that method rather than repeated as literals, so adding a case to the
 * enum cannot silently mis-classify a bucket here.
 *
 * Buckets are emitted as plain `YYYY-MM-DD` strings and **gaps are filled
 * server-side**, so the chart never draws a hole and the client never has to
 * invent one. The client must label them as calendar labels without
 * constructing a `Date` in a local zone, or an operator outside UTC sees the
 * last bucket shifted by a day.
 */
final class WalletLedgerVolumeQuery
{
    public function __construct(private readonly ReferenceDataCache $cache) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(?int $tenantId = null, ?int $currencyId = null, int $days = 30): array
    {
        $days = max(1, $days);
        $today = Carbon::today();
        $to = $today->copy()->endOfDay();
        $from = $today->copy()->subDays($days - 1);
        $rows = $this->groupedRows($today, $to, $tenantId, $currencyId);

        if ($days > 1) {
            $key = implode(':', [$currencyId ?? 'all', $today->toDateString(), $days, $today->getTimezone()->getName()]);
            $yesterday = $today->copy()->subDay()->endOfDay();
            $history = $this->cache->remember(
                'wallet-ledger-history',
                $tenantId,
                $key,
                fn (): Collection => $this->groupedRows($from, $yesterday, $tenantId, $currencyId),
                (int) config('wallet.insights_cache_ttl_seconds', 300),
            );
            $rows = $rows->union($history);
        }

        $buckets = [];
        $creditTotal = Money::zero();
        $debitTotal = Money::zero();
        $creditCount = 0;
        $debitCount = 0;

        for ($offset = 0; $offset < $days; $offset++) {
            $day = $from->copy()->addDays($offset)->format('Y-m-d');
            $row = $rows->get($day);

            $credit = self::money($row?->credit_amount);
            $debit = self::money($row?->debit_amount);
            $creditTotal = Money::add($creditTotal, $credit);
            $debitTotal = Money::add($debitTotal, $debit);
            $creditCount += $row === null ? 0 : (int) $row->credit_count;
            $debitCount += $row === null ? 0 : (int) $row->debit_count;

            $buckets[] = [
                'bucket' => $day,
                'credit_amount' => $credit,
                'debit_amount' => $debit,
                'credit_count' => $row === null ? 0 : (int) $row->credit_count,
                'debit_count' => $row === null ? 0 : (int) $row->debit_count,
            ];
        }

        return [
            'days' => $days,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'buckets' => $buckets,
            'totals' => [
                'credit_amount' => $creditTotal,
                'debit_amount' => $debitTotal,
                'credit_count' => $creditCount,
                'debit_count' => $debitCount,
                'net_amount' => Money::sub($creditTotal, $debitTotal),
            ],
        ];
    }

    /** @return Collection<string, object> */
    private function groupedRows(Carbon $from, Carbon $to, ?int $tenantId, ?int $currencyId): Collection
    {
        // Enum backing values are ints owned by the enum, never request input,
        // so they can be inlined without a bound parameter.
        $creditList = implode(',', array_map('intval', WalletLedgerEntryType::creditValues()));

        return DB::table('wallet_ledger_entries')
            ->when($tenantId, fn ($query, $id) => $query->where('tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('currency_id', (int) $id))
            ->whereBetween('created_at', [$from, $to])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->select([
                DB::raw('DATE(created_at) as bucket'),
                DB::raw("SUM(CASE WHEN entry_type IN ({$creditList}) THEN amount ELSE 0 END) as credit_amount"),
                DB::raw("SUM(CASE WHEN entry_type IN ({$creditList}) THEN 0 ELSE amount END) as debit_amount"),
                DB::raw("SUM(CASE WHEN entry_type IN ({$creditList}) THEN 1 ELSE 0 END) as credit_count"),
                DB::raw("SUM(CASE WHEN entry_type IN ({$creditList}) THEN 0 ELSE 1 END) as debit_count"),
            ])
            ->get()
            ->keyBy(fn (object $row): string => substr((string) $row->bucket, 0, 10));
    }

    private static function money(mixed $value): string
    {
        $amount = $value === null || $value === '' ? '0' : (string) $value;

        return Money::normalize($amount);
    }
}
