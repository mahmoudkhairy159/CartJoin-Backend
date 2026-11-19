<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Enums\CouponRedemptionStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Refund\App\Enums\RefundStatus;

final class CouponCampaignReport
{
    public function generate(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $from = CarbonImmutable::parse($start)->startOfDay()->toDateTimeString();
        $to = CarbonImmutable::parse($end)->addDay()->startOfDay()->toDateTimeString();
        $legacy = $this->attribution($tenantId, $vendorId, legacy: true);
        $invoice = $this->attribution($tenantId, $vendorId, legacy: false);
        $facts = $this->usage(clone $legacy, $from, $to, legacy: true)
            ->unionAll($this->usage(clone $invoice, $from, $to, legacy: false))
            ->unionAll($this->refunds($legacy, $from, $to, legacy: true))
            ->unionAll($this->refunds($invoice, $from, $to, legacy: false));

        $campaigns = $this->summarize($facts);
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

        $campaignVendors = $vendorId === null ? $this->summarize($facts, byVendor: true) : [];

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

    private function attribution(?int $tenantId, ?int $vendorId, bool $legacy): Builder
    {
        $query = DB::table('coupon_redemptions as cr')
            ->join('coupons as c', fn ($join) => $join
                ->on('c.id', '=', 'cr.coupon_id')->on('c.tenant_id', '=', 'cr.tenant_id'))
            ->when($tenantId !== null, fn (Builder $query) => $query->where('cr.tenant_id', $tenantId));

        if ($legacy) {
            $query->whereNull('cr.invoice_id')->leftJoin('orders as o', fn ($join) => $join
                ->on('o.id', '=', 'cr.order_id')->on('o.tenant_id', '=', 'cr.tenant_id'));
        } else {
            $query->join('orders as o', fn ($join) => $join
                ->on('o.invoice_id', '=', 'cr.invoice_id')
                ->on('o.tenant_id', '=', 'cr.tenant_id')
                ->on('o.coupon_id', '=', 'cr.coupon_id')
                ->on('o.currency_id', '=', 'cr.currency_id'))
                ->whereRaw('(o.coupon_discount + COALESCE(o.coupon_shipping_discount, 0)) > 0');
        }

        return $query->when($vendorId !== null, fn (Builder $query) => $query->where('o.vendor_id', $vendorId));
    }

    private function usage(Builder $query, string $from, string $to, bool $legacy): Builder
    {
        $pending = CouponRedemptionStatus::PENDING->value;
        $confirmed = CouponRedemptionStatus::CONFIRMED->value;
        $confirmationDate = $legacy ? 'cr.created_at' : 'COALESCE(cr.confirmed_at, cr.created_at)';
        $shipping = $legacy ? 'COALESCE(cr.shipping_discount_amount, 0)' : 'COALESCE(o.coupon_shipping_discount, 0)';
        $discount = $legacy ? 'cr.discount_amount' : "(o.coupon_discount + {$shipping})";

        $query->where(function (Builder $query) use ($pending, $confirmed, $confirmationDate, $from, $to, $legacy): void {
            $query->where(fn (Builder $query) => $query->where('cr.status', $pending)
                ->where('cr.created_at', '>=', $from)->where('cr.created_at', '<', $to))
                ->orWhere(function (Builder $query) use ($confirmed, $confirmationDate, $from, $to, $legacy): void {
                    $query->where('cr.status', $confirmed)->whereRaw("{$confirmationDate} >= ? AND {$confirmationDate} < ?", [$from, $to]);
                    if (! $legacy) {
                        $this->paidOrders($query);
                    }
                });
        });

        return $this->selectAttribution($query, $legacy)->selectRaw(
            "CASE WHEN cr.status = ? THEN cr.id END AS reserved_id,
             CASE WHEN cr.status = ? THEN cr.id END AS confirmed_id,
             CASE WHEN cr.status = ? THEN {$discount} ELSE 0 END AS discount,
             CASE WHEN cr.status = ? THEN {$shipping} ELSE 0 END AS shipping_discount,
             NULL AS refund_id, 0 AS refunded",
            [$pending, $confirmed, $confirmed, $confirmed],
        );
    }

    private function refunds(Builder $query, string $from, string $to, bool $legacy): Builder
    {
        $query->join('refunds as r', fn ($join) => $join
            ->on('r.order_id', '=', 'o.id')->on('r.tenant_id', '=', 'o.tenant_id')->on('r.currency_id', '=', 'o.currency_id'))
            ->where('cr.status', CouponRedemptionStatus::CONFIRMED->value)
            ->where('r.status', RefundStatus::SUCCEEDED->value)
            ->whereRaw('COALESCE(r.settled_at, r.updated_at) >= ? AND COALESCE(r.settled_at, r.updated_at) < ?', [$from, $to]);
        $this->paidOrders($query);

        if ($legacy) {
            // Use the frozen coupon on the order when available. With no
            // frozen ID, only an unambiguous single legacy claim can own a refund.
            $query->where(fn (Builder $query) => $query->whereNull('cr.currency_id')->orWhereColumn('cr.currency_id', 'r.currency_id'))
                ->whereNotExists(fn (Builder $other) => $other->selectRaw('1')->from('coupon_redemptions as modern')
                    ->whereColumn('modern.tenant_id', 'o.tenant_id')->whereColumn('modern.invoice_id', 'o.invoice_id'))
                ->where(fn (Builder $query) => $query->whereColumn('o.coupon_id', 'cr.coupon_id')
                    ->orWhere(fn (Builder $query) => $query->whereNull('o.coupon_id')->whereNotExists(
                        fn (Builder $other) => $other->selectRaw('1')->from('coupon_redemptions as other')
                            ->whereColumn('other.tenant_id', 'cr.tenant_id')->whereColumn('other.order_id', 'cr.order_id')
                            ->whereNull('other.invoice_id')->whereColumn('other.id', '<>', 'cr.id')
                            ->where('other.status', CouponRedemptionStatus::CONFIRMED->value),
                    )));
        }

        return $this->selectAttribution($query, $legacy)->selectRaw(
            'NULL AS reserved_id, NULL AS confirmed_id, 0 AS discount, 0 AS shipping_discount,
             r.id AS refund_id, r.amount AS refunded',
        );
    }

    private function selectAttribution(Builder $query, bool $legacy): Builder
    {
        $historicCode = $legacy
            ? 'CASE WHEN o.coupon_id = cr.coupon_id THEN o.coupon_code END, '
            : '';

        return $query->selectRaw(
            "cr.tenant_id, cr.coupon_id, COALESCE(cr.coupon_code, {$historicCode}c.code) AS coupon_code,
             c.coupon_batch_id, COALESCE(cr.currency_id, o.currency_id) AS currency_id, o.vendor_id",
        );
    }

    private function paidOrders(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNotNull('o.paid_at')->orWhereIn('o.payment_status', [
            PaymentStatusCode::PAID->value,
            PaymentStatusCode::PARTIAL_REFUND->value,
            PaymentStatusCode::REFUNDED->value,
        ]));
    }

    private function summarize(Builder $facts, bool $byVendor = false): array
    {
        $query = DB::query()->fromSub($facts, 'f')->leftJoin('currencies as currency', 'currency.id', '=', 'f.currency_id')
            ->join('tenants as tenant', 'tenant.id', '=', 'f.tenant_id')
            ->leftJoin('coupon_batches as batch', fn ($join) => $join
                ->on('batch.id', '=', 'f.coupon_batch_id')->on('batch.tenant_id', '=', 'f.tenant_id'))
            ->select('f.tenant_id', 'tenant.code as tenant_code', 'f.coupon_id', 'f.coupon_code', 'f.currency_id', 'currency.code as currency_code')
            ->addSelect('batch.id as batch_id', 'batch.name as batch_name')
            ->selectRaw('COUNT(DISTINCT f.reserved_id) AS reserved_uses, COUNT(DISTINCT f.confirmed_id) AS confirmed_uses,
                ROUND(SUM(f.discount), 2) AS discount_total, ROUND(SUM(f.shipping_discount), 2) AS shipping_discount_total,
                COUNT(DISTINCT f.refund_id) AS refund_count, ROUND(SUM(f.refunded), 2) AS refunded_total')
            ->groupBy('f.tenant_id', 'tenant.code', 'f.coupon_id', 'f.coupon_code', 'f.currency_id', 'currency.code')
            ->groupBy('batch.id', 'batch.name')
            ->orderBy('f.tenant_id')->orderBy('f.coupon_code')->orderBy('f.coupon_id')->orderBy('f.currency_id');

        if ($byVendor) {
            $query->leftJoin('vendors as vendor', 'vendor.id', '=', 'f.vendor_id')
                ->addSelect('f.vendor_id', 'vendor.slug as vendor_slug')->groupBy('f.vendor_id', 'vendor.slug')->orderBy('f.vendor_id');
        }

        return $query->get()->map(fn ($row): array => [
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
