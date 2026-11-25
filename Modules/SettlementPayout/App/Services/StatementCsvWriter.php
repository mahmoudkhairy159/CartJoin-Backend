<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\LazyCollection;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\SettlementPayout\App\Contracts\StatementLedgerRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Exceptions\IncompleteStatementLedger;
use Modules\SettlementPayout\App\Models\StatementExport;
use Modules\SettlementPayout\App\Support\SettlementMath;

final readonly class StatementCsvWriter
{
    private const COLUMNS = ['kind', 'tenant_id', 'vendor_id', 'currency_id', 'currency_code', 'from_utc_inclusive', 'to_utc_exclusive',
        'posted_at_utc', 'effective_at_utc', 'direction', 'amount', 'source_amount', 'balance', 'source_id', 'settlement_id',
        'settlement_number', 'line_id', 'line_type', 'source_settlement_id', 'order_id', 'order_item_id', 'refund_id',
        'refund_item_id', 'commission_id', 'adjustment_id', 'payout_id', 'payout_number', 'period_start_utc', 'period_end_utc',
        'bank_reconciliation', 'bank_entry_id'];

    public function __construct(private CommissionFinanceReportInterface $commission, private StatementLedgerRepositoryInterface $ledger) {}

    /** @param resource $stream */
    public function write(StatementExport $export, string $currencyCode, $stream): void
    {
        $commission = $export->statement_type === StatementExportType::COMMISSION;
        $start = $export->getRawOriginal('period_start');
        $end = $export->getRawOriginal('period_end');
        if (! $commission && $this->ledger->hasIncompleteSettlementEffects($export->tenant_id, $export->vendor_id, $export->currency_id, $end)) {
            throw new IncompleteStatementLedger('A posted settlement effect lacks its posting timestamp or ledger scope.');
        }

        $opening = '0.00';
        if ($start > '1000-01-01 00:00:00') {
            foreach ($this->effects($export, '1000-01-01 00:00:00', $start) as $entry) {
                $opening = SettlementMath::add($opening, (string) $entry['amount']);
            }
        }

        $scope = ['tenant_id' => $export->tenant_id, 'vendor_id' => $export->vendor_id, 'currency_id' => $export->currency_id,
            'currency_code' => $currencyCode, 'from_utc_inclusive' => $this->timestamp($start), 'to_utc_exclusive' => $this->timestamp($end)];
        $this->writeRow($stream, self::COLUMNS);
        $this->writeEntry($stream, ['kind' => 'opening_balance', 'posted_at_utc' => $scope['from_utc_inclusive'], 'balance' => $opening] + $scope);

        $closing = $opening;
        foreach (LazyCollection::make(fn () => $this->effects($export, $start, $end))->chunk(200) as $chunk) {
            $rows = $chunk->values()->all();
            $links = $commission ? $this->ledger->commissionLinks($export->tenant_id, $export->vendor_id, $export->currency_id, $rows, now('UTC')->toDateTimeString()) : [];
            foreach ($rows as $index => $entry) {
                $entry += $links[$index] ?? [];
                $entry['amount'] = SettlementMath::normalizeScale($entry['amount']);
                $entry['source_amount'] = SettlementMath::normalizeScale($entry['source_amount'] ?? $entry['amount']);
                $entry['direction'] = match (SettlementMath::cmp($entry['amount'], '0.00')) {
                    1 => 'credit',
                    -1 => 'debit',
                    default => 'none',
                };
                $metadata = json_decode($entry['metadata'] ?? '{}', true);
                foreach (['order_id', 'order_item_id', 'refund_id', 'commission_id'] as $reference) {
                    $entry[$reference] = $metadata[$reference] ?? $entry[$reference] ?? null;
                }
                $entry['source_settlement_id'] = $metadata['source_settlement_id'] ?? $entry['source_settlement_id']
                    ?? ((int) ($entry['line_type'] ?? 0) === SettlementLineType::CARRY_FORWARD->value ? $entry['source_id'] : null);
                $entry['posted_at_utc'] = $this->timestamp($entry['posted_at']);
                $entry['effective_at_utc'] = $this->timestamp($metadata['source_effective_at'] ?? $entry['effective_at'] ?? $entry['posted_at']);
                $entry['period_start_utc'] = $this->timestamp($entry['period_start'] ?? null);
                $entry['period_end_utc'] = $this->timestamp($entry['period_end'] ?? null);
                $entry['kind'] ??= 'settlement_line';
                if ($entry['kind'] === 'payout') {
                    $entry['bank_reconciliation'] = isset($entry['bank_entry_id']) ? 'matched' : 'unmatched';
                } elseif ($entry['kind'] === 'payout_return' && isset($entry['bank_entry_id'])) {
                    $entry['bank_reconciliation'] = 'verified_return';
                }
                $closing = SettlementMath::add($closing, $entry['amount']);
                $entry['balance'] = $closing;
                $this->writeEntry($stream, $entry + $scope);
            }
        }
        $this->writeEntry($stream, ['kind' => 'closing_balance', 'posted_at_utc' => $scope['to_utc_exclusive'], 'balance' => $closing] + $scope);
    }

    private function effects(StatementExport $export, string $from, string $to): iterable
    {
        try {
            if ($export->statement_type === StatementExportType::COMMISSION) {
                yield from $this->commission->statementEffects($export->tenant_id, $export->vendor_id, $export->currency_id, $from, $to);
            } else {
                yield from $this->settlementEffects($export, $from, $to);
            }
        } catch (\DomainException $exception) {
            throw new IncompleteStatementLedger('The financial ledger is incomplete.', previous: $exception);
        }
    }

    private function settlementEffects(StatementExport $export, string $from, string $to): iterable
    {
        // Each statement header precedes its lines in the ledger. Payout rows
        // use a separate clock and do not contribute to a statement line sum.
        $statementNet = '0.00';
        $lineTotal = '0.00';
        foreach ($this->ledger->settlementEffects($export->tenant_id, $export->vendor_id, $export->currency_id, $from, $to) as $entry) {
            if ($entry['line_id'] !== null) {
                $lineTotal = SettlementMath::add($lineTotal, (string) $entry['source_amount']);
            } elseif ($entry['payout_id'] === null) {
                $this->assertStatementNet($statementNet, $lineTotal);
                $statementNet = (string) $entry['source_amount'];
                $lineTotal = '0.00';
            }
            yield $entry;
        }
        $this->assertStatementNet($statementNet, $lineTotal);
    }

    private function assertStatementNet(string $statementNet, string $lineTotal): void
    {
        if (SettlementMath::cmp($statementNet, $lineTotal) !== 0) {
            throw new IncompleteStatementLedger('The scoped settlement lines do not reconcile to the closed statement.');
        }
    }

    private function timestamp(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $date = CarbonImmutable::parse($value, 'UTC')->utc();

        return $date->format($date->micro === 0 ? 'Y-m-d\TH:i:sP' : 'Y-m-d\TH:i:s.uP');
    }

    private function writeEntry($stream, array $row): void
    {
        foreach (['amount', 'source_amount', 'balance'] as $column) {
            if (isset($row[$column])) {
                $row[$column] = \Modules\BaseModule\App\Support\ExportMoney::format((string) $row[$column]);
            }
        }
        $this->writeRow($stream, array_map(static fn (string $column) => $row[$column] ?? '', self::COLUMNS));
    }

    private function writeRow($stream, array $row): void
    {
        $safe = array_map(static function (mixed $value): mixed {
            if (is_string($value) && preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $value)
                && ! preg_match('/^-?[\d,]+\.\d{2}$/D', $value)) {
                return "'".$value;
            }

            return $value;
        }, $row);

        if (fputcsv($stream, $safe, escape: '') === false) {
            throw new \RuntimeException('Could not write the statement export.');
        }
    }
}
