<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionAdjustmentRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Contracts\CommissionFinanceReportRepositoryInterface;
use Modules\Commission\App\Contracts\OrderItemCommissionRepositoryInterface;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Queries\CommissionSettlementQuery;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Commission\App\Support\RecognizedCommission;
use Modules\Commission\App\Support\SettlementSourceWindow;

final readonly class CommissionFinanceReportService implements CommissionFinanceReportInterface
{
    public function __construct(
        private OrderItemCommissionRepositoryInterface $originals,
        private CommissionAdjustmentRepositoryInterface $adjustments,
        private CommissionSettlementQuery $settlement,
        private TenantContextInterface $context,
        private CommissionFinanceReportRepositoryInterface $reports,
    ) {}

    public function forPeriod(?int $tenantId, ?int $vendorId, string $from, string $to, bool $breakdown = false): array
    {
        $resolvedTenant = $this->context->id();
        abort_unless($resolvedTenant === null || $resolvedTenant === $tenantId, 404);

        [$from, $to] = SettlementSourceWindow::normalize($from, $to);

        return DB::transaction(fn () => $this->collect($tenantId, $vendorId, $from, $to, $breakdown));
    }

    public function forAdmin(int $tenantId, ?string $fromDate, ?string $toDate): array
    {
        $from = $fromDate ?? '1000-01-01';
        $to = $toDate === null ? '9999-01-01' : CarbonImmutable::parse($toDate, 'UTC')->addDay()->toDateTimeString();
        $facts = $this->forPeriod($tenantId, null, $from, $to, breakdown: true);
        $codes = $this->reports->currencyCodes(array_keys($facts));
        $rows = [];
        foreach ($facts as $currencyId => $fact) {
            $earned = $fact['commission_earned'];
            $gross = $fact['recognized_gross'];
            $reversed = bcsub('0.00', $fact['commission_adjustments'], 2);
            $rows[] = [
                'currency_id' => $currencyId,
                'currency_code' => $codes->get($currencyId),
                'by_vendor' => $fact['by_vendor'],
                'by_category' => array_values($fact['by_category']),
                'take_rate' => [
                    'total_commission' => $earned,
                    'total_gross' => $gross,
                    'take_rate' => $this->ratio($earned, $gross),
                ],
                'clawback_ratio' => [
                    'total_commission' => $earned,
                    'total_clawback' => $reversed,
                    'clawback_ratio' => $fact['complete'] ? $this->ratio($reversed, $earned) : null,
                ],
                'net_commission' => $fact['net_commission'],
                'manual_vendor_adjustments' => $fact['manual_vendor_adjustments'],
                'unknown_automatic_adjustment_count' => $fact['unknown_automatic_adjustment_count'],
                'pending_refund_effect_count' => $fact['pending_refund_effect_count'],
                'complete' => $fact['complete'],
            ];
        }

        return ['currency_rows' => $rows] + (count($rows) === 1 ? $rows[0] : []);
    }

    public function statementEffects(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable
    {
        $summary = $this->forPeriod($tenantId, $vendorId, $from, $to)[$currencyId] ?? null;
        if ($summary !== null && ! $summary['complete']) {
            throw new DomainException('Commission statement has an unresolved refund effect.');
        }

        $fees = $this->statementFeeRows($tenantId, $vendorId, $currencyId, $from, $to);
        $adjustments = $this->statementAdjustmentRows($tenantId, $vendorId, $currencyId, $from, $to);
        while ($fees->valid() || $adjustments->valid()) {
            $takeFee = $fees->valid() && (! $adjustments->valid() || $fees->current()['posted_at'] <= $adjustments->current()['posted_at']);
            $next = $takeFee ? $fees : $adjustments;
            yield $next->current();
            $next->next();
        }
    }

    private function statementFeeRows(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): \Generator
    {
        foreach ($this->originals->statementFees($tenantId, $vendorId, $currencyId, $from, $to) as $row) {
            yield [
                'kind' => 'commission', 'source_id' => $row->id,
                'posted_at' => ($row->available_at ?? $row->created_at)->utc()->format('Y-m-d H:i:s.u'),
                'amount' => bcsub('0.00', (string) $row->commission_amount, 2),
                'order_id' => $row->order_id, 'order_item_id' => $row->order_item_id, 'commission_id' => $row->id,
            ];
        }
    }

    private function statementAdjustmentRows(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): \Generator
    {
        foreach ($this->adjustments->statementAdjustments($tenantId, $vendorId, $currencyId, $from, $to) as $row) {
            $automatic = in_array($row->type, [CommissionAdjustmentType::REFUND, CommissionAdjustmentType::RETURN], true);
            if ($automatic && ! RecognizedCommission::adjustmentOriginal($row)) {
                continue;
            }
            yield [
                'kind' => $automatic ? 'commission_reversal' : 'manual_adjustment', 'source_id' => $row->id,
                'posted_at' => CarbonImmutable::parse($row->source_effective_at, 'UTC')->utc()->format('Y-m-d H:i:s.u'),
                'amount' => $automatic ? bcsub('0.00', (string) $row->amount, 2) : (string) $row->amount,
                'order_id' => $row->order_id, 'order_item_id' => $row->order_item_id, 'refund_id' => $row->refund_id,
                'commission_id' => $row->order_item_commission_id, 'adjustment_id' => $row->id,
                'source_settlement_id' => $row->source_settlement_id,
            ];
        }
    }

    private function collect(?int $tenantId, ?int $vendorId, string $from, string $to, bool $breakdown): array
    {
        $facts = $this->reports->recognizedTotals($tenantId, $vendorId, $from, $to, $breakdown, app()->getLocale());

        $currencies = [];
        foreach ($facts['totals'] as $row) {
            $currencies[(int) $row->currency_id] = array_replace($this->emptyCurrency(), [
                'recognized_gross' => CommissionMath::roundHalfUp($row->gross, 2),
                'commission_earned' => CommissionMath::roundHalfUp($row->fee, 2),
                'commission_count' => (int) $row->row_count,
            ]);
        }

        if ($breakdown) {
            $this->breakdowns($facts, $currencies);
        }

        $this->adjustments->eachReportingBatch($tenantId, $vendorId, $from, $to,
            function (Collection $rows) use (&$currencies): void {
                foreach ($rows->groupBy(fn ($row): string => "$row->tenant_id:$row->vendor_id:$row->currency_id") as $group) {
                    $this->addAdjustments($group, $currencies);
                }
            });

        $this->addPendingRefunds($tenantId, $vendorId, $from, $to, $currencies);

        foreach ($currencies as &$entry) {
            $entry['complete'] = $entry['unknown_automatic_adjustment_count'] === 0 && $entry['pending_refund_effect_count'] === 0;
            $entry['net_commission'] = $entry['complete']
                ? bcadd($entry['commission_earned'], $entry['commission_adjustments'], 2)
                : null;
        }
        unset($entry);

        ksort($currencies);

        return $currencies;
    }

    private function addAdjustments(Collection $rows, array &$currencies): void
    {
        $first = $rows->first();
        $tenantId = (int) $first->tenant_id;
        $vendorId = (int) $first->vendor_id;
        $currencyId = (int) $first->currency_id;

        try {
            $proofs = $this->settlement->recognizedAdjustmentProofs($rows, $tenantId, $vendorId, $currencyId);
        } catch (DomainException) {
            // A malformed legacy refund must not make valid neighbors disappear.
            $proofs = [];
            foreach ($rows as $row) {
                try {
                    $proofs += $this->settlement->recognizedAdjustmentProofs(collect([$row]), $tenantId, $vendorId, $currencyId);
                } catch (DomainException) {
                    // The missing proof is reflected in completeness below.
                }
            }
        }

        foreach ($rows as $row) {
            $automatic = in_array($row->type, [CommissionAdjustmentType::REFUND, CommissionAdjustmentType::RETURN], true);
            if ($automatic && $row->original_id !== null && ! RecognizedCommission::adjustmentOriginal($row)) {
                continue;
            }
            $currencies[$currencyId] ??= $this->emptyCurrency();
            $entry = &$currencies[$currencyId];
            $amount = (string) $row->amount;
            if (! $automatic) {
                $entry['manual_vendor_adjustments'] = bcadd($entry['manual_vendor_adjustments'], $amount, 2);
                $entry['manual_vendor_adjustment_count']++;
            } elseif (isset($proofs[$row->id]) && bccomp($amount, '0', 2) < 0) {
                $entry['commission_adjustments'] = bcadd($entry['commission_adjustments'], $amount, 2);
            } else {
                $entry['unknown_automatic_adjustment_count']++;
            }
        }
    }

    private function breakdowns(array $facts, array &$currencies): void
    {
        foreach ($facts['vendors'] as $row) {
            $currencies[(int) $row->currency_id]['by_vendor'][] = [
                'vendor_id' => (int) $row->vendor_id,
                'vendor_name' => $facts['vendorNames']->get($row->vendor_id),
                'commission_count' => (int) $row->row_count,
                'gross_commission' => CommissionMath::roundHalfUp($row->fee, 2),
                'gross_base' => CommissionMath::roundHalfUp($row->gross, 2),
            ];
        }

        foreach ($facts['categories'] as $row) {
            $categoryId = filter_var($row->captured_category_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            $key = $categoryId ?? 0;
            $currencyId = (int) $row->currency_id;
            $bucket = $currencies[$currencyId]['by_category'][$key] ?? ['category_id' => $categoryId, 'commission_count' => 0, 'gross_commission' => '0.00'];
            $bucket['commission_count'] += (int) $row->row_count;
            $bucket['gross_commission'] = bcadd($bucket['gross_commission'], CommissionMath::roundHalfUp($row->fee, 2), 2);
            $currencies[$currencyId]['by_category'][$key] = $bucket;
        }
    }

    private function addPendingRefunds(?int $tenantId, ?int $vendorId, string $from, string $to, array &$currencies): void
    {
        foreach ($this->reports->pendingRefundCounts($tenantId, $vendorId, $from, $to) as $row) {
            $currencyId = (int) $row->currency_id;
            $currencies[$currencyId] ??= $this->emptyCurrency();
            $currencies[$currencyId]['pending_refund_effect_count'] = (int) $row->pending_count;
        }
    }

    private function ratio(string $numerator, string $denominator): ?string
    {
        if (bccomp($denominator, '0.00', 2) <= 0) {
            return null;
        }

        return CommissionMath::roundHalfUp(bcmul(bcdiv($numerator, $denominator, 8), '100', 6), 2);
    }

    private function emptyCurrency(): array
    {
        return [
            'recognized_gross' => '0.00',
            'commission_earned' => '0.00',
            'commission_count' => 0,
            'commission_adjustments' => '0.00',
            'manual_vendor_adjustments' => '0.00',
            'manual_vendor_adjustment_count' => 0,
            'unknown_automatic_adjustment_count' => 0,
            'pending_refund_effect_count' => 0,
            'by_vendor' => [],
            'by_category' => [],
        ];
    }
}
