<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Contracts\CohortFundingRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\CohortPaymentEvidence;

final class CohortFundingRepository extends CustomBaseRepository implements CohortFundingRepositoryInterface
{
    public function model(): string
    {
        return CohortPaymentEvidence::class;
    }

    public function observePayment(array $source, ?array $capture): void
    {
        DB::transaction(function () use ($source, $capture): void {
            DB::table('cohort_payment_evidence')->insertOrIgnore($source);
            $query = DB::table('cohort_payment_evidence')->where('tenant_id', $source['tenant_id'])->where('payment_id', $source['payment_id']);
            $original = (clone $query)->lockForUpdate()->first();
            $valid = $source['source_valid'] === 1;
            foreach (['invoice_id', 'order_id', 'payment_intent_id', 'currency_id'] as $field) {
                $valid = $valid && $original->{$field} == $source[$field];
            }
            if (! $valid) {
                (clone $query)->update(['source_valid' => 0]);
            }
            if ($source['is_test'] === 1) {
                (clone $query)->update(['is_test' => 1]);
            }
            if ($capture !== null) {
                // A conflicting pre-capture group remains unknown; it never funds either target.
                $query->where('captured', 0)->update($capture);
            }
        });
    }

    public function observeOrder(array $source): void
    {
        DB::table('cohort_order_funding_evidence')->insertOrIgnore($source);
    }

    public function payments(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        return $this->group(DB::table('cohort_payment_evidence'), $tenantId, $invoiceId, $orderId)->get();
    }

    public function settlements(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        $query = DB::table('cohort_order_funding_evidence')->where('tenant_id', $tenantId);

        return ($invoiceId !== null ? $query->where('invoice_id', $invoiceId) : $query->where('order_id', $orderId)->whereNull('invoice_id'))->get();
    }

    public function hasPayment(int $tenantId, int $paymentId): bool
    {
        return DB::table('cohort_payment_evidence')->where('tenant_id', $tenantId)->where('payment_id', $paymentId)->exists();
    }

    public function orders(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        $query = DB::table('orders')->where('tenant_id', $tenantId);

        return ($invoiceId !== null ? $query->where('invoice_id', $invoiceId) : $query->where('id', $orderId)->whereNull('invoice_id'))
            ->get(['id', 'tenant_id', 'invoice_id', 'settlement_completed_at', 'payment_status', 'status']);
    }

    public function sourcePayments(int $tenantId, ?int $invoiceId, ?int $orderId): Collection
    {
        return $this->group(DB::table('payments'), $tenantId, $invoiceId, $orderId)->get(['id', 'status', 'paid_at']);
    }

    public function intentIsTest(int $tenantId, ?int $intentId): bool
    {
        if ($intentId === null) {
            return false;
        }
        $intent = DB::table('payment_intents')->where('tenant_id', $tenantId)->where('id', $intentId)->first(['provider_intent_id', 'metadata']);
        $metadata = $intent ? json_decode((string) $intent->metadata, true) : null;

        return str_starts_with((string) ($intent?->provider_intent_id ?? ''), 'CJTEST-') || in_array($metadata['is_test'] ?? false, [true, 1, '1'], true);
    }

    public function targetIsValid(int $tenantId, ?int $invoiceId, ?int $orderId): bool
    {
        if (($invoiceId === null) === ($orderId === null)) {
            return false;
        }

        return $invoiceId !== null
            ? DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)->exists()
            : DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->whereNull('invoice_id')->exists();
    }

    public function intentMatches(int $tenantId, ?int $intentId, ?int $invoiceId, ?int $orderId, int $currencyId): bool
    {
        if ($intentId === null) {
            return true;
        }

        return $this->group(DB::table('payment_intents'), $tenantId, $invoiceId, $orderId)
            ->where('id', $intentId)->where('currency_id', $currencyId)->exists();
    }

    public function zeroChargeCouponProof(int $tenantId, int $orderId): ?object
    {
        return DB::table('cohort_order_funding_evidence as oe')
            ->join('orders as o', fn ($join) => $join->on('o.id', '=', 'oe.order_id')
                ->on('o.tenant_id', '=', 'oe.tenant_id')->on('o.invoice_id', '=', 'oe.invoice_id')
                ->on('o.currency_id', '=', 'oe.currency_id'))
            ->join('invoices as i', fn ($join) => $join->on('i.id', '=', 'oe.invoice_id')
                ->on('i.tenant_id', '=', 'oe.tenant_id')->on('i.currency_id', '=', 'oe.currency_id'))
            ->join('coupon_redemptions as cr', fn ($join) => $join->on('cr.invoice_id', '=', 'oe.invoice_id')
                ->on('cr.tenant_id', '=', 'oe.tenant_id')->on('cr.coupon_id', '=', 'o.coupon_id')
                ->on('cr.currency_id', '=', 'oe.currency_id'))
            ->join('cohort_payment_evidence as pe', fn ($join) => $join->on('pe.invoice_id', '=', 'oe.invoice_id')
                ->on('pe.tenant_id', '=', 'oe.tenant_id')->on('pe.currency_id', '=', 'oe.currency_id'))
            ->join('payments as p', fn ($join) => $join->on('p.id', '=', 'pe.payment_id')
                ->on('p.tenant_id', '=', 'pe.tenant_id')->on('p.invoice_id', '=', 'pe.invoice_id')
                ->on('p.currency_id', '=', 'pe.currency_id'))
            ->where('oe.tenant_id', $tenantId)->where('oe.order_id', $orderId)
            ->where('oe.source_valid', 1)->where('oe.grand_total', 0)
            ->where('oe.wallet_total', 0)->where('oe.gift_card_total', 0)->where('oe.loyalty_discount_total', 0)
            // BE-2 item 6: exact-allocation snapshots are v3+, not v3 only.
            ->where('o.pricing_snapshot_version', '>=', 3)->where('o.status', '!=', OrderStatusCode::CANCELLED->value)
            ->where('o.payment_status', PaymentStatusCode::PAID->value)->whereNull('o.settlement_review_at')
            ->where('i.status', InvoiceStatus::PAID->value)->where('i.grand_total', 0)
            ->where('cr.status', 'confirmed')->whereNotNull('cr.confirmed_at')
            ->where('pe.captured', 1)->where('pe.source_valid', 1)->where('pe.is_test', 0)->where('pe.captured_amount', 0)
            ->whereNull('pe.order_id')->whereNull('pe.payment_intent_id')
            ->whereNotNull('pe.paid_at')->whereNotNull('pe.captured_observed_at')
            ->where('p.status', PaymentStatusCode::PAID->value)->where('p.amount', 0)
            ->where('p.provider', PaymentGatewayProvider::SYSTEM_CREDIT->value)
            ->where('p.metadata->settled_by', PaymentGatewayProvider::SYSTEM_CREDIT->value)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('order_items as oi')
                ->whereColumn('oi.order_id', 'o.id')->whereColumn('oi.tenant_id', 'o.tenant_id')
                ->whereColumn('oi.vendor_id', 'o.vendor_id')->where('oi.tenant_coupon_funding', '>', 0))
            ->orderBy('pe.payment_id')
            ->first(['oe.settled_at', 'oe.observed_at', 'cr.confirmed_at', 'pe.paid_at', 'pe.captured_observed_at']);
    }

    private function group($query, int $tenantId, ?int $invoiceId, ?int $orderId)
    {
        $query->where('tenant_id', $tenantId);

        return $invoiceId !== null
            ? $query->where('invoice_id', $invoiceId)->whereNull('order_id')
            : $query->where('order_id', $orderId)->whereNull('invoice_id');
    }
}
