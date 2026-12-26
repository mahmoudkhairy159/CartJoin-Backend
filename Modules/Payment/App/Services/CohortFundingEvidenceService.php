<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CohortFundingEvidenceInterface;
use Modules\Payment\App\Contracts\CohortFundingRepositoryInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;

final class CohortFundingEvidenceService implements CohortFundingEvidenceInterface
{
    public function __construct(private readonly CohortFundingRepositoryInterface $evidence) {}

    public function observePayment(Payment $payment, bool $isNew = false): void
    {
        // Code may arrive before its additive schema. Such history remains unknown, never backfilled as genuine.
        if (! Schema::hasTable('cohort_payment_evidence')) {
            return;
        }
        $isTest = in_array($payment->metadata['is_test'] ?? false, [true, 1, '1'], true)
            || str_starts_with((string) $payment->provider_transaction_id, 'CJTEST-')
            || $this->evidence->intentIsTest((int) $payment->tenant_id, $payment->payment_intent_id === null ? null : (int) $payment->payment_intent_id);
        $capturedStatuses = [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED];
        if (! $isNew && ! $isTest
            && ! $this->evidence->hasPayment((int) $payment->tenant_id, (int) $payment->id)
            && (! $payment->wasChanged('status') || in_array($payment->getOriginal('status'), $capturedStatuses, true))) {
            return; // A legacy row touch/refund is not a new capture proof.
        }
        $capture = in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)
            ? ['captured' => 1, 'captured_amount' => (string) $payment->amount,
                'paid_at' => $payment->paid_at?->utc()->format('Y-m-d H:i:s'), 'captured_observed_at' => now()->utc()] : null;
        $amountValid = $this->supportedAmount((string) $payment->amount);
        if ($capture !== null && ! $amountValid) {
            $capture['captured_amount'] = null;
        }
        $this->evidence->observePayment([
            'tenant_id' => (int) $payment->tenant_id, 'payment_id' => (int) $payment->id,
            'invoice_id' => $payment->invoice_id, 'order_id' => $payment->order_id,
            'payment_intent_id' => $payment->payment_intent_id,
            'currency_id' => (int) $payment->currency_id, 'is_test' => $isTest ? 1 : 0,
            'source_valid' => $amountValid && $this->evidence->targetIsValid((int) $payment->tenant_id, $payment->invoice_id, $payment->order_id)
                && $this->evidence->intentMatches((int) $payment->tenant_id, $payment->payment_intent_id, $payment->invoice_id, $payment->order_id, (int) $payment->currency_id) ? 1 : 0,
            'captured' => 0, 'observed_at' => now()->utc(),
        ], $capture);
    }

    public function observeOrder(Order $order, bool $isNew = false): void
    {
        if ($order->settlement_completed_at === null || $order->settlement_review_at !== null
            || ! in_array($order->payment_status, [OrderPaymentStatus::PAID, OrderPaymentStatus::PARTIAL_REFUND, OrderPaymentStatus::REFUNDED], true)
            || ! Schema::hasTable('cohort_order_funding_evidence')) {
            return;
        }
        if (! $isNew && ! ($order->wasChanged('settlement_completed_at') && $order->getOriginal('settlement_completed_at') === null)) {
            return; // Never reconstruct historical tender facts from a mutable legacy order.
        }
        $totals = [];
        $valid = true;
        foreach (['grand_total', 'wallet_total', 'gift_card_total', 'loyalty_discount_total'] as $field) {
            $amount = (string) ($order->{$field} ?? '0.00');
            $supported = $this->supportedAmount($amount);
            $valid = $valid && $supported;
            $totals[$field] = $supported ? $amount : '0.00';
        }
        $this->evidence->observeOrder([
            'tenant_id' => (int) $order->tenant_id, 'order_id' => (int) $order->id,
            'invoice_id' => $order->invoice_id, 'currency_id' => (int) $order->currency_id,
            ...$totals, 'source_valid' => $valid ? 1 : 0,
            'settled_at' => CarbonImmutable::parse($order->settlement_completed_at, 'UTC')->utc(),
            'internal_committed_at' => $order->internal_tenders_committed_at?->utc(), 'observed_at' => now()->utc(),
        ]);
    }

    private function supportedAmount(string $amount): bool
    {
        // Reporting evidence must never overflow its canonical DECIMAL(10,2) and interrupt a legacy financial write.
        return preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount) === 1 && bccomp($amount, '99999999.99', 2) <= 0;
    }
}
