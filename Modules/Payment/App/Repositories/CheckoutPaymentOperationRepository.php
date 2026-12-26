<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Models\Invoice;
use Modules\Payment\App\Contracts\CheckoutPaymentOperationRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Exceptions\InvoicePaymentUnavailable;
use Modules\Payment\App\Models\CheckoutPaymentOperation;
use Modules\Payment\App\Models\PaymentIntent;

final class CheckoutPaymentOperationRepository extends CustomBaseRepository implements CheckoutPaymentOperationRepositoryInterface
{
    public function model(): string
    {
        return CheckoutPaymentOperation::class;
    }

    public function forInvoice(Invoice $invoice): Builder
    {
        return CheckoutPaymentOperation::query()->where('tenant_id', $invoice->tenant_id)
            ->where('invoice_id', $invoice->id);
    }

    public function stage(Invoice $invoice, ?string $provider, string $amount): void
    {
        $applePay = $provider === 'paymob_apple_pay';
        $method = PaymentGatewayProviderCode::tryFromWire($applePay ? 'paymob' : $provider);
        $operation = $this->forInvoice($invoice)->create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'reference' => (string) Str::uuid(),
            'amount' => $amount,
            'apple_pay' => $applePay,
            ...($method !== null ? ['provider' => $method] : []),
            'blocked_at' => $method === null && bccomp($amount, '0.00', 2) > 0 ? now() : null,
        ]);

        if (! $operation->exists) {
            throw new \RuntimeException('Checkout operation was not persisted.');
        }

        // Registered after the OrderPlaced callbacks. A crash before or during
        // delivery leaves the per-source notification receipts to the sweeper.
        DB::afterCommit(fn () => $this->forInvoice($invoice)->update(['notified_at' => now()]));
    }

    /** Called under the same invoice lock and transaction that inserts the new intent. */
    public function reserve(Invoice $invoice, PaymentGatewayProvider $provider, string $amount, ?int $retryAfter): ?CheckoutPaymentOperation
    {
        $operation = $this->forInvoice($invoice)->lockForUpdate()->first();
        if ($retryAfter !== null) {
            $lastPayment = $invoice->payments()->where('tenant_id', $invoice->tenant_id)->latest('id')->lockForUpdate()->first();
            if ((int) $lastPayment?->id !== $retryAfter || $operation?->pending()) {
                throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
            }
        } elseif ($operation && ! $operation->pending()) {
            // A delayed worker must never turn into a retry of a declined first attempt.
            throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
        }
        if ($operation && bccomp($operation->amount, $amount, 2) !== 0) {
            // A cancelled vendor leg can reduce an uncollected COD balance.
            // Keep the original operation unchanged. The remaining order
            // allocations are recomputed and matched under the same lock.
            if ($retryAfter !== null && $lastPayment?->provider === PaymentGatewayProvider::COD
                && $lastPayment->status === PaymentStatus::FAILED && $lastPayment->paid_at === null
                && isset($lastPayment->metadata['initial_cod_amount'])
                && bccomp($amount, (string) $lastPayment->amount, 2) < 0
                && in_array($provider, [PaymentGatewayProvider::COD, PaymentGatewayProvider::SYSTEM_CREDIT], true)) {
                return null;
            }
            throw new InvoicePaymentUnavailable(__('payment::app.payment-terms-frozen'));
        }

        return $operation?->payment_intent_id === null ? $operation : null;
    }

    public function current(Invoice $invoice): ?CheckoutPaymentOperation
    {
        return $this->forInvoice($invoice)->first();
    }

    public function blockUnallocated(Invoice $invoice): void
    {
        $this->forInvoice($invoice)->whereNull('payment_intent_id')->update(['blocked_at' => now()]);
    }

    public function assignIntent(CheckoutPaymentOperation $operation, PaymentIntent $intent): void
    {
        if ((int) $operation->tenant_id !== (int) $intent->tenant_id
            || (int) $operation->invoice_id !== (int) $intent->invoice_id
            || ! $operation->update(['payment_intent_id' => $intent->id])) {
            throw new \RuntimeException('Unable to associate the checkout operation with its payment intent.');
        }
    }
}
