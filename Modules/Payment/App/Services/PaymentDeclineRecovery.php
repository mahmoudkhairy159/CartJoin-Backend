<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Contracts\CarrierBookingHoldInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CheckoutDocumentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentAttemptRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentDeclineRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ReconciliationCase;

final readonly class PaymentDeclineRecovery
{
    private const FUNDED = [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED];

    public function __construct(
        private CaseLedger $ledger,
        private Container $container,
        private PaymentRepositoryInterface $payments,
        private PaymentAttemptRepositoryInterface $attempts,
        private CheckoutDocumentRepositoryInterface $documents,
        private PaymentDeclineRepositoryInterface $declines,
    ) {}

    public function record(Payment $payment): void
    {
        $tenantId = (int) $payment->tenant_id;
        $source = [
            'payment_id' => $payment->id,
            'payment_intent_id' => $payment->payment_intent_id,
            'invoice_id' => $payment->invoice_id,
            'provider' => $payment->provider->value,
            'currency_id' => $payment->currency_id,
        ];

        // BE-3: a decline no longer cancels anything immediately. The cases
        // carry their work into the future — due at the end of the retry
        // window measured from the FIRST failure — and the scheduled sweep
        // (ReconcilePaymentWork → sweep) cancels the orders and the draft
        // invoice only once the buyer's window to retry has lapsed. The
        // invoice-level case dedupes on its subject, so its due date stays
        // pinned to the FIRST failure; per-order cases skip creation when an
        // open case for the same order already exists, so a second decline
        // can never extend the window past the first failure's deadline.
        $dueAt = now()->addHours(max(1, (int) config('payment.decline_retry_window_hours', 24)));

        $allocations = $payment->frozenOrderAllocations()?->keyBy('order_id');
        foreach ($payment->affectedOrderIds() as $orderId) {
            if ($this->declines->pendingOrderDecline($tenantId, (int) $orderId)) {
                continue;
            }
            $amount = $payment->order_id !== null ? $payment->amount : $allocations?->get($orderId)?->external_amount;
            $this->ledger->open('payment', $tenantId, 'decline_cleanup', 'payment:'.$payment->id.':order:'.$orderId,
                [...$source, 'order_id' => $orderId, 'amount' => $amount], 'provider_decline_requires_cleanup', 'open', $dueAt);
        }
        if ($payment->invoice_id !== null) {
            $this->ledger->open('payment', $tenantId, 'decline_invoice_finalization', 'invoice:'.$payment->invoice_id,
                [...$source, 'amount' => $payment->amount], 'provider_decline_requires_invoice_closure', 'open', $dueAt);
        }
    }

    public function runForPayment(Payment $payment, string $reason): void
    {
        $this->declines->dueDeclines((int) $payment->tenant_id, (int) $payment->id)
            ->each(fn (ReconciliationCase $case) => $this->run($case, $reason));
    }

    public function retainLegacyFailure(Payment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $this->payments->lockTenant((int) $payment->tenant_id);
            $locked = $this->attempts->lockPayment((int) $payment->tenant_id, (int) $payment->id);
            if ($locked === null || $locked->status !== PaymentStatus::FAILED) {
                return;
            }
            if (($locked->metadata['checkout_closed_by_provider'] ?? false) !== true) {
                $this->payments->saveChanges($locked, ['metadata' => [...($locked->metadata ?? []), 'checkout_closed_by_provider' => true]]);
            }
            $this->record($locked);
        }, 3);
    }

    public function sweep(int $tenantId): void
    {
        $this->declines->dueDeclines($tenantId)->each(fn (ReconciliationCase $case) => $this->run($case));
    }

    private function run(ReconciliationCase $case, string $reason = 'Verified provider decline.'): void
    {
        try {
            DB::transaction(fn () => $this->ledger->finish($case, $this->check($case, $reason), $case->revision), 3);
        } catch (\Throwable $error) {
            Log::warning('Payment decline cleanup deferred.', [
                'tenant_id' => (int) $case->tenant_id, 'case_id' => (int) $case->id, 'error_type' => $error::class,
            ]);
            $this->ledger->finish($case, new CaseCheckResult('waiting_for_evidence', 'decline_cleanup_deferred'), $case->revision);
        }
    }

    public function check(ReconciliationCase $case, string $reason = 'Verified provider decline.'): CaseCheckResult
    {
        return DB::transaction(function () use ($case, $reason): CaseCheckResult {
            $current = $this->ledger->locked($case);
            if ($current->state === 'resolved') {
                return new CaseCheckResult('resolved', $current->reason);
            }
            if ($current->lease_token !== $case->lease_token || $current->revision !== $case->revision) {
                return new CaseCheckResult('waiting_for_evidence', 'check_superseded');
            }
            $payment = $this->attempts->lockPayment((int) $current->tenant_id, (int) $current->payment_id);
            if ($payment === null || ($payment->metadata['checkout_closed_by_provider'] ?? false) !== true) {
                return new CaseCheckResult('needs_review', 'provider_decline_unverified');
            }
            if (in_array($payment->status, self::FUNDED, true)) {
                return new CaseCheckResult('resolved', 'decline_superseded_by_capture');
            }
            if ($payment->status !== PaymentStatus::FAILED) {
                return new CaseCheckResult('needs_review', 'provider_decline_unverified');
            }

            return match ($current->kind) {
                'decline_cleanup' => $this->cancelOrder($current, $payment, $reason),
                'decline_invoice_finalization' => $this->finalizeInvoice($current, $payment, $reason),
                default => new CaseCheckResult('needs_review', 'case_kind_unavailable'),
            };
        }, 3);
    }

    private function cancelOrder(ReconciliationCase $case, Payment $payment, string $reason): CaseCheckResult
    {
        $tenantId = (int) $payment->tenant_id;
        $order = $this->documents->lockOrder($tenantId, (int) $case->order_id);
        if ($order === null || ! in_array((int) $order->id, $payment->affectedOrderIds(), true)) {
            return new CaseCheckResult('needs_review', 'decline_order_scope_mismatch');
        }
        if ($order->status === OrderStatus::CANCELLED) {
            return new CaseCheckResult('resolved', 'decline_order_cancelled');
        }
        if ($this->orderFunded($order)) {
            return new CaseCheckResult('resolved', 'decline_superseded_by_capture');
        }
        if (($order->invoice_id !== null && $this->container->make(FlashSalePaymentState::class)->isUnresolved($tenantId, (int) $order->invoice_id))
            || $this->attempts->hasUnresolvedOrderPayment($tenantId, (int) $order->id)) {
            return new CaseCheckResult('waiting_for_evidence', 'decline_other_attempt_unresolved');
        }
        if ($order->settlement_review_at !== null || $order->internal_tenders_committed_at !== null
            || in_array($order->status, [OrderStatus::SHIPPED, OrderStatus::DELIVERED, OrderStatus::REFUND_REQUESTED, OrderStatus::REFUNDED], true)
            || in_array($order->shipping_status, [ShippingStatus::SHIPPED, ShippingStatus::DELIVERED, ShippingStatus::RETURNED], true)
            || $this->container->make(PhysicalHandoffReadInterface::class)->hasForOrder($tenantId, (int) $order->id)
            || ($this->container->bound(CarrierBookingHoldInterface::class)
                && $this->container->make(CarrierBookingHoldInterface::class)->forOrder($tenantId, (int) $order->id))) {
            return new CaseCheckResult('needs_review', 'decline_order_has_obligation');
        }

        $order = $this->container->make(OrderServiceInterface::class)->failOrder($order, $reason);

        return $order->status === OrderStatus::CANCELLED
            ? new CaseCheckResult('resolved', 'decline_order_cancelled')
            : new CaseCheckResult('waiting_for_evidence', 'decline_order_still_open');
    }

    private function orderFunded(Order $order): bool
    {
        if ($order->settlement_completed_at !== null || in_array($order->payment_status,
            [OrderPaymentStatus::PAID, OrderPaymentStatus::PARTIAL_REFUND, OrderPaymentStatus::REFUNDED], true)) {
            return true;
        }

        return $this->attempts->orderHasCapture($order);
    }

    private function finalizeInvoice(ReconciliationCase $case, Payment $payment, string $reason): CaseCheckResult
    {
        if ($payment->invoice_id === null || (int) $case->invoice_id !== (int) $payment->invoice_id) {
            return new CaseCheckResult('needs_review', 'decline_invoice_scope_mismatch');
        }
        $tenantId = (int) $payment->tenant_id;
        $invoiceId = (int) $payment->invoice_id;
        $invoice = $this->documents->invoice($tenantId, $invoiceId, lock: true);
        if ($invoice === null) {
            return new CaseCheckResult('needs_review', 'decline_invoice_scope_mismatch');
        }
        if ($invoice->status === InvoiceStatus::CANCELLED) {
            return new CaseCheckResult('resolved', 'decline_invoice_cancelled');
        }
        $paymentState = $this->container->make(FlashSalePaymentState::class);
        if ($paymentState->hasCapture($tenantId, $invoiceId)
            || $this->attempts->hasLegacyCapture($tenantId, $invoiceId)
            || in_array($invoice->status,
                [InvoiceStatus::PAID, InvoiceStatus::PARTIALLY_CREDITED, InvoiceStatus::CREDITED], true)) {
            return new CaseCheckResult('resolved', 'decline_superseded_by_capture');
        }
        if ($this->documents->hasLiveOrders($invoice)
            || $paymentState->isUnresolved($tenantId, $invoiceId)
            || $this->attempts->hasUnresolvedLegacyPayment($tenantId, $invoiceId)) {
            return new CaseCheckResult('waiting_for_evidence', 'decline_invoice_still_open');
        }

        $this->container->make(InvoiceServiceInterface::class)->cancel($invoice, $reason);

        return new CaseCheckResult('resolved', 'decline_invoice_cancelled');
    }
}
