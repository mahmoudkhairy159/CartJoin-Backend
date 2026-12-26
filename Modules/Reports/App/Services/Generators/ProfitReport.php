<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Reports\App\Contracts\CommerceReportReadRepositoryInterface;
use Modules\Reports\App\Contracts\ProfitReportRepositoryInterface;
use Modules\Reports\App\Support\ReportDefinitions;

final readonly class ProfitReport
{
    public const DEFINITION_VERSION = ReportDefinitions::PROFIT;

    public function __construct(
        private CommissionFinanceReportInterface $fees,
        private TenantContextInterface $context,
        private MerchantFundingReadInterface $funding,
        private ProfitReportRepositoryInterface $records,
        private CommerceReportReadRepositoryInterface $commerce,
    ) {}

    public function generate(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $resolvedTenant = $this->context->id();
        abort_unless($resolvedTenant === null || $resolvedTenant === $tenantId, 404);

        $from = CarbonImmutable::parse($start, 'UTC')->startOfDay()->toDateTimeString();
        $to = CarbonImmutable::parse($end, 'UTC')->addDay()->startOfDay()->toDateTimeString();
        $asOf = CarbonImmutable::now('UTC');
        $rollout = $this->funding->rolloutAt();
        $fees = $this->fees->forPeriod($tenantId, $vendorId, $from, $to);
        $sales = $this->sales($tenantId, $vendorId, $from, $to, $asOf, $rollout);
        $refunds = $this->refunds($tenantId, $vendorId, $from, $to, $asOf, $rollout);
        $settled = $this->records->closedStatementMovement($tenantId, $vendorId, $from, $to);
        $paid = $this->records->vendorPaid($tenantId, $vendorId, $from, $to);
        $returned = $this->records->vendorReturned($tenantId, $vendorId, $from, $to);

        $currencyIds = array_unique([...array_keys($fees), ...array_keys($sales), ...array_keys($refunds), ...array_keys($settled), ...array_keys($paid), ...array_keys($returned)]);
        sort($currencyIds, SORT_NUMERIC);
        $codes = $this->commerce->currencyCodes($currencyIds);
        $rows = [];
        foreach ($currencyIds as $id) {
            $fee = $fees[$id] ?? [];
            $sale = $sales[$id] ?? [];
            $refundRows = $refunds[$id] ?? [];
            $gross = $sale['gross_sales'] ?? '0.00';
            $refund = $refundRows['refunds'] ?? '0.00';
            $unknownOrders = $sale['unproven_captured_order_count'] ?? 0;
            $unknownRefunds = $refundRows['unproven_refund_count'] ?? 0;
            $rows[] = [
                'currency_id' => (int) $id,
                'currency_code' => $codes->get($id),
                'gross_sales' => $gross,
                'refunds' => $refund,
                'net_sales' => $unknownOrders === 0 && $unknownRefunds === 0 ? bcsub($gross, $refund, 2) : null,
                'discounts' => $sale['discounts'] ?? '0.00',
                'tax_collected' => $sale['tax_collected'] ?? '0.00',
                'shipping_collected' => $sale['shipping_collected'] ?? '0.00',
                'order_count' => $sale['order_count'] ?? 0,
                'refund_count' => $refundRows['refund_count'] ?? 0,
                'recorded_legacy_order_count' => $sale['recorded_legacy_order_count'] ?? 0,
                'unproven_captured_order_count' => $unknownOrders,
                'unproven_refund_count' => $unknownRefunds,
                'commission_earned' => $fee['commission_earned'] ?? '0.00',
                'commission_adjustments' => $fee['commission_adjustments'] ?? '0.00',
                'net_commission' => $fee === [] ? '0.00' : $fee['net_commission'],
                'manual_vendor_adjustments' => $fee['manual_vendor_adjustments'] ?? '0.00',
                'manual_vendor_adjustment_count' => $fee['manual_vendor_adjustment_count'] ?? 0,
                'unknown_automatic_adjustment_count' => $fee['unknown_automatic_adjustment_count'] ?? 0,
                'pending_refund_effect_count' => $fee['pending_refund_effect_count'] ?? 0,
                'fee_summary_complete' => $fee['complete'] ?? true,
                'closed_statement_movement' => $this->money($settled[$id]->amount ?? null),
                'vendor_paid' => $this->money($paid[$id]->amount ?? null),
                'vendor_paid_bank_matched' => $this->money($paid[$id]->matched_amount ?? null),
                'vendor_payout_returns' => $this->money($returned[$id]->amount ?? null),
                'vendor_net_paid' => bcsub($this->money($paid[$id]->amount ?? null), $this->money($returned[$id]->amount ?? null), 2),
            ];
        }

        return ['currency_rows' => $rows];
    }

    private function sales(?int $tenantId, ?int $vendorId, string $from, string $to, CarbonImmutable $asOf, ?string $rollout): array
    {
        $sales = [];
        $this->records->eachSaleBatch($tenantId, $vendorId, $from, $to, function (Collection $rows) use (&$sales, $asOf, $rollout): void {
            $proofs = $this->fundingProofs($rows, $asOf);
            foreach ($rows as $row) {
                $state = $this->fundingState($row, $proofs, $rollout);
                if ($state === 'test') {
                    continue;
                }
                $sale =& $sales[(int) $row->currency_id];
                if ($state === 'unknown') {
                    $sale['unproven_captured_order_count'] = ($sale['unproven_captured_order_count'] ?? 0) + 1;

                    continue;
                }
                foreach (['gross_sales' => 'grand_total', 'discounts' => 'discount_total', 'tax_collected' => 'tax_total', 'shipping_collected' => 'shipping_total'] as $metric => $column) {
                    $sale[$metric] = bcadd($sale[$metric] ?? '0.00', $this->money($row->{$column}), 2);
                }
                $sale['order_count'] = ($sale['order_count'] ?? 0) + 1;
                if ($state === 'legacy') {
                    $sale['recorded_legacy_order_count'] = ($sale['recorded_legacy_order_count'] ?? 0) + 1;
                }
            }
        });

        return $sales;
    }

    private function refunds(?int $tenantId, ?int $vendorId, string $from, string $to, CarbonImmutable $asOf, ?string $rollout): array
    {
        $refunds = [];
        $this->records->eachRefundBatch($tenantId, $vendorId, $from, $to, function (Collection $rows) use (&$refunds, $asOf, $rollout): void {
            $proofs = $this->fundingProofs($rows, $asOf);
            foreach ($rows as $row) {
                $state = $this->fundingState($row, $proofs, $rollout);
                if ($state === 'test') {
                    continue;
                }
                $refund =& $refunds[(int) $row->currency_id];
                if ($state === 'unknown') {
                    $refund['unproven_refund_count'] = ($refund['unproven_refund_count'] ?? 0) + 1;

                    continue;
                }
                $refund['refunds'] = bcadd($refund['refunds'] ?? '0.00', $this->money($row->amount), 2);
                $refund['refund_count'] = ($refund['refund_count'] ?? 0) + 1;
            }
        });

        return $refunds;
    }

    private function fundingProofs(Collection $rows, CarbonImmutable $asOf): array
    {
        $proofs = [];
        foreach ($rows->groupBy('tenant_id') as $tenantId => $children) {
            $ids = $children->pluck('order_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
            $proofs[$tenantId] = $this->funding->forOrders((int) $tenantId, $ids, $asOf);
        }

        return $proofs;
    }

    private function fundingState(object $row, array $proofs, ?string $rollout): string
    {
        $state = $proofs[$row->tenant_id][$row->order_id]['state'] ?? null;
        if ($state === 'observed' || $state === 'test') {
            return $state;
        }

        return $rollout !== null && $row->paid_at !== null && CarbonImmutable::parse($row->paid_at, 'UTC')->lt(CarbonImmutable::parse($rollout, 'UTC'))
            ? 'legacy'
            : 'unknown';
    }

    private function money(mixed $amount): string
    {
        return CommissionMath::roundHalfUp($amount ?? '0.00', 2);
    }
}
