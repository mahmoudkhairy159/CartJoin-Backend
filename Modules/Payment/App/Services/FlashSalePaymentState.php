<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CheckoutDocumentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentAttemptRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Enums\PaymentStatus;

final class FlashSalePaymentState
{
    public function __construct(
        private readonly PaymentRepositoryInterface $payments,
        private readonly PaymentAttemptRepositoryInterface $attempts,
        private readonly PaymentIntentRepositoryInterface $intents,
        private readonly CheckoutDocumentRepositoryInterface $documents,
        private readonly PhysicalHandoffReadInterface $handoff,
    ) {}

    public function isUnresolved(int $tenantId, int $invoiceId): bool
    {
        return $this->attempts->hasUnresolvedPayment($tenantId, $invoiceId)
            || $this->intents->hasOpenHostedAttempt($tenantId, $invoiceId);
    }

    /** @return list<int> */
    public function invoicesBlockingCancellation(int $tenantId, array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $pending = collect($this->attempts->unresolvedInvoiceIds($tenantId, $invoiceIds))
            ->merge($this->intents->openHostedInvoiceIds($tenantId, $invoiceIds));
        $codInvoices = array_diff($this->attempts->uncollectedCodInvoiceIds($tenantId, $invoiceIds), $pending->all());

        if ($codInvoices !== []) {
            $pending = $pending->merge($this->handoff->invoicesWithHandoff($tenantId, $codInvoices))
                ->merge($this->payments->invoiceIdsWithPhysicalRelease($tenantId, $codInvoices));
        }

        return $pending->map(static fn ($id): int => (int) $id)->unique()->values()->all();
    }

    public function hasCapture(int $tenantId, int $invoiceId): bool
    {
        return $this->attempts->hasCapture($tenantId, $invoiceId);
    }

    public function cancelUnfundedManualAttempts(int $tenantId, int $invoiceId): void
    {
        $this->attempts->cancelUnfundedManualAttempts($tenantId, $invoiceId);
    }

    public function cancelUnfundedBankAttempts(int $tenantId, int $invoiceId): void
    {
        if ($this->hasCapture($tenantId, $invoiceId)) {
            return;
        }

        $this->attempts->cancelUnfundedBankAttempts($tenantId, $invoiceId);
    }

    public function codTermsAreFrozen(int $tenantId, int $invoiceId): bool
    {
        return $this->attempts->hasUncollectedCod($tenantId, $invoiceId)
            && ($this->handoff->hasForInvoice($tenantId, $invoiceId) || $this->payments->invoiceHasPhysicalRelease($tenantId, $invoiceId));
    }

    /** Called by Order cancellation while holding the tenant lock. */
    public function reconcileUncollectedCod(Order $cancelled): void
    {
        $tenantId = (int) $cancelled->tenant_id;
        $invoiceId = (int) $cancelled->invoice_id;
        if ($this->hasCapture($tenantId, $invoiceId)) {
            return;
        }
        $payment = $this->attempts->lockUncollectedCod($tenantId, $invoiceId);
        if ($payment === null) {
            return;
        }
        if ($this->handoff->hasForInvoice($tenantId, $invoiceId) || $this->payments->invoiceHasPhysicalRelease($tenantId, $invoiceId)) {
            throw new \DomainException('COD terms are frozen after physical handoff.');
        }

        $due = $this->payments->expectedFulfillmentAmount($cancelled, $payment);
        if (bccomp((string) $payment->amount, $due, 2) === 0) {
            return;
        }
        $metadata = $payment->metadata ?? [];
        $metadata['initial_cod_amount'] ??= (string) $payment->amount;

        if (($metadata['has_order_allocations'] ?? false) === true) {
            $this->payments->saveChanges($payment, ['status' => PaymentStatus::FAILED, 'metadata' => $metadata]);
            $this->intents->changeCodIntent($payment, ['status' => PaymentIntentStatusCode::CANCELLED->value]);
            $paymentId = (int) $payment->id;
            DB::afterCommit(function () use ($tenantId, $invoiceId, $paymentId): void {
                $invoice = $this->documents->invoice($tenantId, $invoiceId);
                if ($invoice === null || ! $this->documents->hasLiveOrders($invoice)) {
                    return;
                }

                try {
                    app(PaymentService::class)->replaceCancelledCod($invoice, $paymentId);
                } catch (\Throwable $error) {
                    report($error);
                }
            });

            return;
        }

        if (bccomp($due, '0.00', 2) > 0) {
            $this->payments->saveChanges($payment, ['amount' => $due, 'metadata' => $metadata]);
            $this->intents->changeCodIntent($payment, ['amount' => $due]);

            return;
        }

        $this->payments->saveChanges($payment, ['status' => PaymentStatus::FAILED, 'metadata' => $metadata]);
        $this->intents->changeCodIntent($payment, ['status' => PaymentIntentStatusCode::CANCELLED->value]);
        $invoice = $this->documents->invoice($tenantId, $invoiceId);
        if ($invoice !== null && $this->documents->hasLiveOrders($invoice)) {
            app(PaymentInitiatorInterface::class)->initiate($invoice);
            $settlement = $this->attempts->latestSystemCredit($tenantId, $invoiceId);
            if ($settlement !== null) {
                $this->payments->saveChanges($settlement, ['metadata' => [...($settlement->metadata ?? []), 'initial_cod_amount' => $metadata['initial_cod_amount']]]);
            }
        }
    }
}
