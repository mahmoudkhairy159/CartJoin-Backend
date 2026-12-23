<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider as Provider;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Repositories\PaymentRepository;

final class FlashSalePaymentState
{
    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly PhysicalHandoffReadInterface $handoff,
    ) {}

    public function isUnresolved(int $tenantId, int $invoiceId): bool
    {
        return $this->pendingPayments($tenantId)->where('invoice_id', $invoiceId)->exists()
            || $this->pendingIntents($tenantId)->where('invoice_id', $invoiceId)->exists();
    }

    /** @return list<int> */
    public function invoicesBlockingCancellation(int $tenantId, array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        $pending = $this->pendingPayments($tenantId)->whereIn('invoice_id', $invoiceIds)->pluck('invoice_id')
            ->merge($this->pendingIntents($tenantId)->whereIn('invoice_id', $invoiceIds)->pluck('invoice_id'));
        $codInvoices = $this->uncollectedCodForTenant($tenantId)->whereIn('invoice_id', $invoiceIds)
            ->distinct()->pluck('invoice_id')->diff($pending)->all();

        if ($codInvoices !== []) {
            $pending = $pending->merge($this->handoff->invoicesWithHandoff($tenantId, $codInvoices))
                ->merge($this->payments->invoiceIdsWithPhysicalRelease($tenantId, $codInvoices));
        }

        return $pending->map(static fn ($id): int => (int) $id)->unique()->values()->all();
    }

    private function pendingPayments(int $tenantId): Builder
    {
        return Payment::query()->where('tenant_id', $tenantId)->where(function (Builder $query): void {
            $query->where(fn (Builder $row) => $row->where('provider', Provider::PAYMOB->value)
                ->where('status', PaymentStatusCode::PENDING->value))
                ->orWhere(fn (Builder $row) => $row->where('provider', Provider::BANK_TRANSFER->value)
                    ->where('status', PaymentStatusCode::PENDING_APPROVAL->value));
        });
    }

    private function pendingIntents(int $tenantId): Builder
    {
        return PaymentIntent::query()->where('tenant_id', $tenantId)
            ->where('provider', Provider::PAYMOB->value)->whereIn('status', [
                PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value,
            ]);
    }

    public function hasCapture(int $tenantId, int $invoiceId): bool
    {
        return $this->payments($tenantId, $invoiceId)->whereIn('status', [
            PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
        ])->exists();
    }

    public function cancelUnfundedManualAttempts(int $tenantId, int $invoiceId): void
    {
        $this->payments($tenantId, $invoiceId)->whereIn('provider', [Provider::BANK_TRANSFER->value, Provider::COD->value])
            ->where('status', PaymentStatusCode::AWAITING_CONFIRMATION->value)
            ->update(['status' => PaymentStatusCode::FAILED->value]);
    }

    public function cancelUnfundedBankAttempts(int $tenantId, int $invoiceId): void
    {
        if ($this->hasCapture($tenantId, $invoiceId)) {
            return;
        }

        $this->payments($tenantId, $invoiceId)->where('provider', Provider::BANK_TRANSFER->value)
            ->where('status', PaymentStatusCode::AWAITING_CONFIRMATION->value)
            ->whereNull('proof_path')->update(['status' => PaymentStatusCode::FAILED->value]);
    }

    public function codTermsAreFrozen(int $tenantId, int $invoiceId): bool
    {
        return $this->uncollectedCod($tenantId, $invoiceId)->exists()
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
        $payment = $this->uncollectedCod($tenantId, $invoiceId)->latest('id')->lockForUpdate()->first();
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
        $intent = PaymentIntent::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)
            ->where('provider', Provider::COD->value)->whereKey($payment->payment_intent_id);

        if (($metadata['has_order_allocations'] ?? false) === true) {
            $payment->update(['status' => PaymentStatus::FAILED, 'metadata' => $metadata]);
            $intent->update(['status' => PaymentIntentStatusCode::CANCELLED->value]);
            $paymentId = (int) $payment->id;
            DB::afterCommit(function () use ($tenantId, $invoiceId, $paymentId): void {
                $invoice = Invoice::query()
                    ->where('tenant_id', $tenantId)->find($invoiceId);
                if ($invoice === null || ! $invoice->orders()->where('tenant_id', $tenantId)
                    ->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists()) {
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
            $payment->update(['amount' => $due, 'metadata' => $metadata]);
            $intent->update(['amount' => $due]);

            return;
        }

        $payment->update(['status' => PaymentStatus::FAILED, 'metadata' => $metadata]);
        $intent->update(['status' => PaymentIntentStatusCode::CANCELLED->value]);
        $invoice = $cancelled->invoice;
        if ($invoice !== null && $invoice->orders()->where('tenant_id', $tenantId)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists()) {
            app(PaymentInitiatorInterface::class)->initiate($invoice);
            $settlement = $this->payments($tenantId, $invoiceId)->where('provider', Provider::SYSTEM_CREDIT->value)->latest('id')->first();
            $settlement?->update(['metadata' => [...($settlement->metadata ?? []), 'initial_cod_amount' => $metadata['initial_cod_amount']]]);
        }
    }

    private function uncollectedCod(int $tenantId, int $invoiceId): Builder
    {
        return $this->uncollectedCodForTenant($tenantId)->where('invoice_id', $invoiceId);
    }

    private function uncollectedCodForTenant(int $tenantId): Builder
    {
        return Payment::query()->where('tenant_id', $tenantId)->where('provider', Provider::COD->value)
            ->where('status', PaymentStatusCode::AWAITING_CONFIRMATION->value)->whereNull('paid_at');
    }

    private function payments(int $tenantId, int $invoiceId): Builder
    {
        return Payment::query()->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId);
    }
}
