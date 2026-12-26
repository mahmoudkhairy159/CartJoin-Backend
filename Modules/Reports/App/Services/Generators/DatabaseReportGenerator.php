<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Reports\App\Contracts\CommerceReportReadRepositoryInterface;
use Modules\Reports\App\Contracts\ReportGeneratorInterface;

class DatabaseReportGenerator implements ReportGeneratorInterface
{
    // A null tenant is intentional only for the permission-gated platform
    // report surface; tenant and vendor callers always supply tenant_id.
    public function __construct(
        private readonly string $reportKey,
        private readonly CommerceReportReadRepositoryInterface $records,
        private readonly CouponCampaignReport $campaigns,
        private readonly ProfitReport $profit,
    ) {}

    public function key(): string
    {
        return $this->reportKey;
    }

    public function generate(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd): array
    {
        if ($this->reportKey === 'profit') {
            return $this->profit->generate($tenantId, $vendorId, $periodStart, $periodEnd);
        }
        if ($this->reportKey === 'coupons') {
            return $this->campaigns->generate($tenantId, $vendorId, $periodStart, $periodEnd);
        }
        if ($this->reportKey === 'inventory') {
            return $this->records->inventory($tenantId, $vendorId);
        }

        [$start, $end] = $this->bounds($periodStart, $periodEnd, $tenantId);

        return match ($this->reportKey) {
            'revenue' => $this->revenue($tenantId, $vendorId, $start, $end),
            'orders' => $this->records->orders($tenantId, $vendorId, $start, $end),
            'payments' => $this->records->payments($tenantId, $vendorId, $start, $end),
            'shipping' => $this->records->shipping($tenantId, $vendorId, $start, $end),
            'products' => $this->products($tenantId, $vendorId, $start, $end),
            'users' => $this->records->users($tenantId, $vendorId, $start, $end),
            'refunds' => $this->refunds($tenantId, $vendorId, $start, $end),
            default => [],
        };
    }

    private function revenue(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $paidTotal = $refundedTotal = '0.00';
        $count = 0;
        $byCurrency = [];
        foreach ($this->records->capturedByCurrency($tenantId, $vendorId, $start, $end) as $row) {
            $currencyId = (int) $row->currency_id;
            $entry = $this->currencyEntry($currencyId);
            $entry['paid_total'] = $this->money($row->paid_total);
            $entry['net_external'] = $this->money($row->external_total ?? $row->paid_total);
            $entry['payment_count'] = (int) ($row->payment_count ?? 0);
            $byCurrency[$currencyId] = $entry;
            $count += (int) ($row->order_count ?? $row->payment_count);
            $paidTotal = bcadd($paidTotal, $entry['paid_total'], 2);
        }
        foreach ($this->records->capturedByProvider($tenantId, $vendorId, $start, $end) as $row) {
            $currencyId = (int) $row->currency_id;
            if (isset($byCurrency[$currencyId])) {
                $byCurrency[$currencyId]['gross_by_provider'][(string) $row->provider] = $this->money($row->amount);
                $byCurrency[$currencyId]['payment_count'] += (int) ($row->payment_count ?? 0);
            }
        }

        foreach ($this->records->settledByCurrency($tenantId, $vendorId, $start, $end) as $row) {
            $currencyId = (int) $row->currency_id;
            $entry = $byCurrency[$currencyId] ?? $this->currencyEntry($currencyId);
            $entry['refunded_total'] = $this->money($row->refunded_total);
            $entry['refunded_by_rail'] = [
                'external' => $this->money($row->refunded_external),
                'wallet' => $this->money($row->refunded_wallet),
                'gift_card' => $this->money($row->refunded_gift_card),
            ];
            $byCurrency[$currencyId] = $entry;
            $refundedTotal = bcadd($refundedTotal, $entry['refunded_total'], 2);
        }

        $codes = $this->records->currencyCodes(array_keys($byCurrency));
        foreach ($byCurrency as $currencyId => $entry) {
            $entry['currency_code'] = $codes->get($currencyId);
            $entry['net_revenue'] = bcsub($entry['paid_total'], $entry['refunded_total'], 2);
            $entry['net_external'] = bcsub($entry['net_external'], $entry['refunded_by_rail']['external'], 2);
            ksort($entry['gross_by_provider']);
            $byCurrency[$currencyId] = $entry;
        }

        ksort($byCurrency);

        return [
            'paid_total' => $paidTotal,
            'refunded_total' => $refundedTotal,
            'net_revenue' => bcsub($paidTotal, $refundedTotal, 2),
            ($vendorId === null ? 'payment_count' : 'order_count') => $count,
            'by_currency' => array_values($byCurrency),
        ];
    }

    private function currencyEntry(int $currencyId): array
    {
        return [
            'currency_id' => $currencyId,
            'currency_code' => null,
            'paid_total' => '0.00',
            'payment_count' => 0,
            'gross_by_provider' => [],
            'refunded_total' => '0.00',
            'refunded_by_rail' => ['external' => '0.00', 'wallet' => '0.00', 'gift_card' => '0.00'],
            'net_revenue' => '0.00',
            'net_external' => '0.00',
        ];
    }

    private function products(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $rows = $this->records->products($tenantId, $vendorId, $start, $end);

        return ['top_products' => $rows->map(fn ($row): array => ['product_id' => $row->product_id, 'name' => $row->product_name, 'quantity' => (int) $row->quantity, 'revenue' => $this->money($row->revenue), 'refunded' => $this->money($row->refunded)])->all()];
    }

    private function refunds(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        [$byStatusRows, $destinations, $total, $creditNoteRow] = $this->records->refunds($tenantId, $vendorId, $start, $end);
        $byStatus = [];
        $pendingTotal = '0.00';
        $refundCount = 0;
        foreach ($byStatusRows as $row) {
            $status = (int) $row->status;
            $byStatus[$this->enumKey(RefundStatus::tryFrom($status)?->name, $status)] = (int) $row->total;
            $refundCount += (int) $row->total;
            if (in_array($status, [RefundStatus::PENDING->value, RefundStatus::MANUAL_PENDING->value], true)) {
                $pendingTotal = bcadd($pendingTotal, $this->money($row->amount), 2);
            }
        }

        $byDestination = [];
        foreach ($destinations as $row) {
            $destination = (int) $row->destination;
            $byDestination[$this->enumKey(RefundDestination::tryFrom($destination)?->name, $destination)] = (int) $row->total;
        }

        return [
            'refund_count' => $refundCount,
            'by_status' => $byStatus,
            'by_destination' => $byDestination,
            'refunded_total' => $this->money($total),
            'pending_total' => $pendingTotal,
            'credit_note_count' => (int) ($creditNoteRow?->credit_note_count ?? 0),
            'credit_note_total' => $this->money($creditNoteRow?->credit_note_total),
        ];
    }

    /** @return array{0: string, 1: string} */
    private function bounds(string $start, string $end, ?int $tenantId): array
    {
        $settings = \Modules\Settings\App\Contracts\TenantSettingServiceInterface::class;
        $timezone = $tenantId === null || ! app()->bound($settings) ? null : app($settings)->findByTenantId($tenantId)?->timezone;
        $timezone = in_array($timezone, timezone_identifiers_list(), true) ? $timezone : config('app.timezone', 'UTC');

        return [
            CarbonImmutable::parse($start, $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s'),
            CarbonImmutable::parse($end, $timezone)->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    private function money(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }
        if (is_float($value)) {
            $value = number_format($value, 4, '.', '');
        }

        return bcadd((string) $value, '0', 2);
    }

    private function enumKey(?string $name, int $fallback): string
    {
        return $name === null ? (string) $fallback : strtolower($name);
    }
}
