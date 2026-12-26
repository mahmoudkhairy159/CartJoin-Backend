<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Reports\App\Contracts\CouponCampaignReportRepositoryInterface;

final class CouponCampaignReport
{
    public function __construct(private readonly CouponCampaignReportRepositoryInterface $campaigns) {}

    public function generate(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $from = CarbonImmutable::parse($start)->startOfDay()->toDateTimeString();
        $to = CarbonImmutable::parse($end)->addDay()->startOfDay()->toDateTimeString();
        $campaigns = $this->summarize($this->campaigns->campaignRows($tenantId, $vendorId, $from, $to, false));
        $currencies = [];
        foreach ($campaigns as $campaign) {
            if ($campaign['confirmed_uses'] === 0) {
                continue;
            }

            $key = $campaign['currency_id'] ?? 'unknown';
            $totals = $currencies[$key] ?? [
                'currency_id' => $campaign['currency_id'],
                'currency_code' => $campaign['currency_code'],
                'redemption_count' => 0,
                'discount_total' => '0.00',
                'shipping_discount_total' => '0.00',
            ];
            $totals['redemption_count'] += $campaign['confirmed_uses'];
            $totals['discount_total'] = bcadd($totals['discount_total'], $campaign['discount_total'], 2);
            $totals['shipping_discount_total'] = bcadd($totals['shipping_discount_total'], $campaign['shipping_discount_total'], 2);
            $currencies[$key] = $totals;
        }
        ksort($currencies, SORT_NATURAL);
        $currencies = array_values($currencies);

        $campaignVendors = $vendorId === null ? $this->summarize($this->campaigns->campaignRows($tenantId, null, $from, $to, true), byVendor: true) : [];

        return [
            'redemption_count' => array_sum(array_column($currencies, 'redemption_count')),
            'discount_total' => count($currencies) > 1 ? null : ($currencies[0]['discount_total'] ?? '0.00'),
            'currency_totals' => $currencies,
            'campaigns' => $campaigns,
            'batches' => $this->rollUpBatches($campaigns),
            ...($vendorId === null ? [
                'campaign_vendors' => $campaignVendors,
                'batch_vendors' => $this->rollUpBatches($campaignVendors),
            ] : []),
        ];
    }

    private function summarize(Collection $rows, bool $byVendor = false): array
    {
        return $rows->map(fn ($row): array => [
            'coupon_code' => $row->coupon_code,
            'batch_name' => $row->batch_name,
            'batch_id' => $row->batch_id === null ? null : (int) $row->batch_id,
            'tenant_code' => $row->tenant_code,
            'tenant_id' => (int) $row->tenant_id,
            'coupon_id' => (int) $row->coupon_id,
            ...($byVendor ? [
                'vendor_slug' => $row->vendor_slug,
                'vendor_id' => $row->vendor_id === null ? null : (int) $row->vendor_id,
            ] : []),
            'currency_code' => $row->currency_code,
            'currency_id' => $row->currency_id === null ? null : (int) $row->currency_id,
            'reserved_uses' => (int) $row->reserved_uses,
            'confirmed_uses' => (int) $row->confirmed_uses,
            'discount_total' => $this->money($row->discount_total),
            'shipping_discount_total' => $this->money($row->shipping_discount_total),
            'refund_count' => (int) $row->refund_count,
            'refunded_total' => $this->money($row->refunded_total),
        ])->all();
    }

    private function rollUpBatches(array $campaigns): array
    {
        $batches = [];
        foreach ($campaigns as $campaign) {
            if ($campaign['batch_id'] === null) {
                continue;
            }

            // The per-code rows already deduplicate split invoices inside
            // each scope. A redemption belongs to exactly one generated code.
            $key = implode(':', [$campaign['batch_id'], $campaign['currency_id'], $campaign['vendor_id'] ?? null]);
            if (! isset($batches[$key])) {
                unset($campaign['coupon_id'], $campaign['coupon_code']);
                $batches[$key] = $campaign;

                continue;
            }

            foreach (['reserved_uses', 'confirmed_uses', 'refund_count'] as $metric) {
                $batches[$key][$metric] += $campaign[$metric];
            }
            foreach (['discount_total', 'shipping_discount_total', 'refunded_total'] as $metric) {
                $batches[$key][$metric] = bcadd($batches[$key][$metric], $campaign[$metric], 2);
            }
        }

        return array_values($batches);
    }

    private function money(string|float|int $value): string
    {
        return is_float($value) ? number_format($value, 2, '.', '') : bcadd((string) $value, '0', 2);
    }
}
