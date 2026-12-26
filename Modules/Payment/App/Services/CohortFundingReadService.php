<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Payment\App\Contracts\CohortFundingRepositoryInterface;

/** Pure funding read port. Reporting never changes a payment, settlement or receipt. */
final class CohortFundingReadService implements CohortFundingReadInterface
{
    public function __construct(private readonly CohortFundingRepositoryInterface $evidence) {}

    public function forPurchase(int $tenantId, ?int $invoiceId, ?int $orderId, CarbonInterface $asOf): array
    {
        if ($tenantId < 1 || ($invoiceId === null) === ($orderId === null)
            || ! Schema::hasTable('cohort_payment_evidence') || ! Schema::hasTable('cohort_order_funding_evidence')) {
            return $this->outcome('unknown_provenance');
        }
        if (! $this->evidence->targetIsValid($tenantId, $invoiceId, $orderId)) {
            return $this->outcome('unknown_provenance');
        }
        $orders = $this->evidence->orders($tenantId, $invoiceId, $orderId);
        if ($orders->isEmpty()) {
            return $this->outcome('unknown_provenance');
        }
        $settlements = $this->evidence->settlements($tenantId, $invoiceId, $orderId)->keyBy('order_id');
        $sourcePayments = $this->evidence->sourcePayments($tenantId, $invoiceId, $orderId);
        $hasCapturedSource = $sourcePayments->contains(fn ($source) => in_array((int) $source->status,
            [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value], true));
        $orders = $orders->reject(fn ($order) => ! $settlements->has($order->id)
            && (int) $order->status === OrderStatusCode::CANCELLED->value
            && $order->settlement_completed_at === null
            && ! in_array((int) $order->payment_status, [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value], true));
        if ($orders->isEmpty()) {
            return $this->outcome('unpaid');
        }
        foreach ($orders as $order) {
            if (! $settlements->has($order->id)) {
                return $this->outcome($hasCapturedSource || $order->settlement_completed_at !== null || in_array((int) $order->payment_status,
                    [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value], true)
                    ? 'unknown_provenance' : 'unpaid');
            }
        }
        if ($settlements->count() !== $orders->count()) {
            return $this->outcome('unknown_provenance');
        }
        $due = '0.00';
        $value = '0.00';
        $currencyId = null;
        $fundedAt = null;
        foreach ($settlements as $settlement) {
            if ((int) $settlement->source_valid !== 1) {
                return $this->outcome('unknown_provenance');
            }
            if (CarbonImmutable::parse($settlement->settled_at, 'UTC')->greaterThan($asOf)
                || CarbonImmutable::parse($settlement->observed_at, 'UTC')->greaterThan($asOf)) {
                return $this->outcome('unpaid');
            }
            $currencyId ??= (int) $settlement->currency_id;
            if ($currencyId !== (int) $settlement->currency_id) {
                return $this->outcome('unknown_provenance');
            }
            foreach (['grand_total', 'wallet_total', 'gift_card_total', 'loyalty_discount_total'] as $field) {
                if (! $this->nonnegative((string) $settlement->{$field})) {
                    return $this->outcome('unknown_provenance');
                }
            }
            $internal = bcadd((string) $settlement->wallet_total, (string) $settlement->gift_card_total, 2);
            $remaining = bcsub((string) $settlement->grand_total, $internal, 2);
            if (bccomp($remaining, '0.00', 2) < 0) {
                return $this->outcome('unknown_provenance');
            }
            $due = bcadd($due, $remaining, 2);
            $value = bcadd($value, bcadd((string) $settlement->grand_total, (string) $settlement->loyalty_discount_total, 2), 2);
            if (bccomp(bcadd($internal, (string) $settlement->loyalty_discount_total, 2), '0.00', 2) > 0) {
                if ($settlement->internal_committed_at === null) {
                    return $this->outcome('unknown_time');
                }
                $fundedAt = $this->latest($fundedAt, $settlement->internal_committed_at);
            }
        }
        if (bccomp($value, '0.00', 2) <= 0) {
            return $this->outcome('unpaid'); // A free order is not a paid-purchase cohort event.
        }
        $payments = $this->evidence->payments($tenantId, $invoiceId, $orderId);
        $knownIds = $payments->pluck('payment_id')->all();
        foreach ($sourcePayments as $source) {
            if (in_array((int) $source->status, [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value], true)
                && ! in_array($source->id, $knownIds, false)) {
                return $this->outcome('unknown_provenance');
            }
        }
        $captured = '0.00';
        foreach ($payments as $payment) {
            if ((int) $payment->captured !== 1) {
                continue; // Failed/pending test attempts do not contaminate a genuine capture.
            }
            if ($payment->captured_observed_at === null
                || CarbonImmutable::parse($payment->observed_at, 'UTC')->greaterThan($asOf)
                || CarbonImmutable::parse($payment->captured_observed_at, 'UTC')->greaterThan($asOf)) {
                continue; // A late observed/backdated fact cannot rewrite an earlier observation cutoff.
            }
            if ((int) $payment->source_valid !== 1
                || ! $this->evidence->intentMatches($tenantId, $payment->payment_intent_id, $invoiceId, $orderId, (int) $payment->currency_id)) {
                return $this->outcome('unknown_provenance');
            }
            if ($payment->paid_at === null) {
                return $this->outcome((int) $payment->is_test === 1 ? 'test' : 'unknown_time');
            }
            $paidAt = CarbonImmutable::parse($payment->paid_at, 'UTC');
            if ($paidAt->greaterThan($asOf)) {
                continue;
            }
            if ((int) $payment->is_test === 1) {
                return $this->outcome('test');
            }
            if ((int) $payment->currency_id !== $currencyId || ! $this->nonnegative((string) $payment->captured_amount)) {
                return $this->outcome('unknown_provenance');
            }
            $captured = bcadd($captured, (string) $payment->captured_amount, 2);
            if (bccomp((string) $payment->captured_amount, '0.00', 2) > 0) {
                $fundedAt = $this->latest($fundedAt, $payment->paid_at);
            }
        }
        if (bccomp($captured, $due, 2) < 0 || ($fundedAt !== null && $fundedAt->greaterThan($asOf))) {
            return $this->outcome('unpaid');
        }
        if (bccomp($captured, $due, 2) > 0) {
            return $this->outcome('unknown_provenance');
        }

        return $fundedAt === null ? $this->outcome('unknown_time') : ['state' => 'qualified', 'paid_at' => $fundedAt->toIso8601String(),
            'settled_order_ids' => $settlements->pluck('order_id')->map(fn ($id) => (int) $id)->values()->all()];
    }

    private function outcome(string $state): array
    {
        return ['state' => $state, 'paid_at' => null];
    }

    private function latest(?CarbonImmutable $current, string $timestamp): CarbonImmutable
    {
        $candidate = CarbonImmutable::parse($timestamp, 'UTC');

        return $current === null || $candidate->greaterThan($current) ? $candidate : $current;
    }

    private function nonnegative(string $amount): bool
    {
        return preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount) === 1;
    }
}
