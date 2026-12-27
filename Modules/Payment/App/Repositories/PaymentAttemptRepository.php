<?php

declare(strict_types=1);

namespace Modules\Payment\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentAttemptRepositoryInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider as Provider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;

final class PaymentAttemptRepository extends CustomBaseRepository implements PaymentAttemptRepositoryInterface
{
    private const CAPTURED = [
        PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
    ];

    private const OPEN = [
        PaymentStatusCode::PENDING->value, PaymentStatusCode::AWAITING_CONFIRMATION->value, PaymentStatusCode::PENDING_APPROVAL->value,
    ];

    public function model(): string
    {
        return Payment::class;
    }

    private function forTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }

    public function paymentForCase(int $tenantId, int $paymentId): ?Payment
    {
        return $this->forTenant($tenantId)->find($paymentId);
    }

    public function lockPayment(int $tenantId, int $paymentId): ?Payment
    {
        return $this->forTenant($tenantId)->lockForUpdate()->find($paymentId);
    }

    public function lockPaymentOrFail(int $tenantId, int $paymentId): Payment
    {
        return $this->forTenant($tenantId)->lockForUpdate()->findOrFail($paymentId);
    }

    public function hasCapture(int $tenantId, int $invoiceId, ?int $exceptPaymentId = null): bool
    {
        return $this->forTenant($tenantId)->where('invoice_id', $invoiceId)
            ->when($exceptPaymentId !== null, fn ($query) => $query->where('id', '!=', $exceptPaymentId))
            ->whereIn('status', self::CAPTURED)->exists();
    }

    public function hasOpenAttempt(int $tenantId, int $invoiceId): bool
    {
        return $this->forTenant($tenantId)->where('invoice_id', $invoiceId)->whereIn('status', self::OPEN)->exists();
    }

    public function hasExpiredAttempt(int $tenantId, int $invoiceId): bool
    {
        return $this->forTenant($tenantId)->where('invoice_id', $invoiceId)
            ->where('status', PaymentStatusCode::EXPIRED->value)->exists();
    }

    public function hasOpenPaymobPayment(int $tenantId): bool
    {
        return $this->forTenant($tenantId)->where('provider', Provider::PAYMOB->value)
            ->whereIn('status', self::OPEN)->exists();
    }

    public function hasGatewayHistory(int $tenantId, Provider $provider): bool
    {
        return $this->forTenant($tenantId)->where('provider', $provider->value)->exists();
    }

    /** Global callback discovery before a tenant is known. A second match disqualifies both. */
    public function transactionMatches(string $provider, string $reference): Collection
    {
        return $this->model->newQuery()->where('provider', $provider)
            ->where('provider_transaction_id', $reference)->limit(2)->get();
    }

    public function intentMatches(PaymentIntent $intent, bool $lock = false): Collection
    {
        return $this->forTenant((int) $intent->tenant_id)->where('payment_intent_id', $intent->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->limit(2)->get();
    }

    public function hasPaymentForIntent(PaymentIntent $intent): bool
    {
        return $this->forTenant((int) $intent->tenant_id)->where('payment_intent_id', $intent->id)->exists();
    }

    public function publishRecovered(PaymentIntent $intent, Provider $provider, ?bool $isTest = null): Payment
    {
        return $this->requireStored($this->model->newQuery()->create([
            'tenant_id' => $intent->tenant_id,
            'invoice_id' => $intent->invoice_id,
            'payment_intent_id' => $intent->id,
            'provider' => $provider,
            'amount' => $intent->amount,
            'currency_id' => $intent->currency_id,
            'status' => PaymentStatus::PENDING,
            'metadata' => ['has_order_allocations' => true, 'recovered_publication' => true,
                ...($isTest !== null ? ['is_test' => $isTest] : [])],
        ]));
    }

    /** A payment ID comes from the local ledger. The caller verifies the original merchant binding. */
    public function forInquiry(int $paymentId): ?Payment
    {
        $payment = $this->model->newQuery()->find($paymentId);
        if ($payment !== null) {
            $payment->load(['paymentIntent' => fn ($query) => $query->where('tenant_id', $payment->tenant_id)]);
        }

        return $payment;
    }

    /** @return list<int> */
    public function stalePaymentIds(int $tenantId, int $inquiryLimit): array
    {
        return $this->forTenant($tenantId)->where('status', PaymentStatusCode::PENDING->value)
            ->where('inquiry_attempts', '<', $inquiryLimit)
            ->whereHas('paymentIntent', fn ($query) => $query->where('tenant_id', $tenantId)
                ->whereNotNull('expires_at')->where('expires_at', '<=', now()))
            ->orderBy('id')->limit(50)->pluck('id')->all();
    }

    public function latestPendingOnline(int $tenantId, int $invoiceId): ?Payment
    {
        return $this->forTenant($tenantId)->where('invoice_id', $invoiceId)
            ->where('provider', Provider::PAYMOB->value)->where('status', PaymentStatusCode::PENDING->value)
            ->latest('id')->first();
    }

    public function latestSystemCredit(int $tenantId, int $invoiceId): ?Payment
    {
        return $this->forTenant($tenantId)->where('invoice_id', $invoiceId)
            ->where('provider', Provider::SYSTEM_CREDIT->value)->latest('id')->first();
    }

    public function orderHasSystemCredit(int $tenantId, int $orderId): bool
    {
        return $this->forTenant($tenantId)->where('order_id', $orderId)
            ->where('provider', Provider::SYSTEM_CREDIT->value)->exists();
    }

    private function unresolved(Builder $payments): Builder
    {
        return $payments->where(function (Builder $query): void {
            $query->where(fn (Builder $row) => $row->where('provider', Provider::PAYMOB->value)
                ->where('status', PaymentStatusCode::PENDING->value))
                ->orWhere(fn (Builder $row) => $row->where('provider', Provider::BANK_TRANSFER->value)
                    ->where('status', PaymentStatusCode::PENDING_APPROVAL->value));
        });
    }

    public function hasUnresolvedPayment(int $tenantId, int $invoiceId): bool
    {
        return $this->unresolved($this->forTenant($tenantId))->where('invoice_id', $invoiceId)->exists();
    }

    public function unresolvedInvoiceIds(int $tenantId, array $invoiceIds): array
    {
        return $this->unresolved($this->forTenant($tenantId))->whereIn('invoice_id', $invoiceIds)
            ->distinct()->pluck('invoice_id')->all();
    }

    public function hasUnresolvedOrderPayment(int $tenantId, int $orderId): bool
    {
        return $this->unresolved($this->forTenant($tenantId))->where('order_id', $orderId)->exists();
    }

    public function orderHasCapture(Order $order): bool
    {
        $payments = $this->forTenant((int) $order->tenant_id)->whereIn('status', self::CAPTURED);
        if ((clone $payments)->where('order_id', $order->id)->exists()) {
            return true;
        }

        return $order->invoice_id !== null && $payments->where('invoice_id', $order->invoice_id)->get()
            ->contains(fn (Payment $payment): bool => in_array((int) $order->id, $payment->affectedOrderIds(), true));
    }

    private function legacyPayments(int $tenantId, int $invoiceId): Builder
    {
        return $this->forTenant($tenantId)->whereIn('order_id', Order::query()
            ->where('tenant_id', $tenantId)->where('invoice_id', $invoiceId)->select('id'));
    }

    public function hasLegacyCapture(int $tenantId, int $invoiceId): bool
    {
        return $this->legacyPayments($tenantId, $invoiceId)->whereIn('status', self::CAPTURED)->exists();
    }

    public function hasUnresolvedLegacyPayment(int $tenantId, int $invoiceId): bool
    {
        return $this->unresolved($this->legacyPayments($tenantId, $invoiceId))->exists();
    }

    private function uncollectedCod(int $tenantId): Builder
    {
        return $this->forTenant($tenantId)->where('provider', Provider::COD->value)
            ->where('status', PaymentStatusCode::AWAITING_CONFIRMATION->value)->whereNull('paid_at');
    }

    public function uncollectedCodInvoiceIds(int $tenantId, array $invoiceIds): array
    {
        return $this->uncollectedCod($tenantId)->whereIn('invoice_id', $invoiceIds)->distinct()->pluck('invoice_id')->all();
    }

    public function lockUncollectedCod(int $tenantId, int $invoiceId): ?Payment
    {
        return $this->uncollectedCod($tenantId)->where('invoice_id', $invoiceId)->latest('id')->lockForUpdate()->first();
    }

    public function hasUncollectedCod(int $tenantId, int $invoiceId): bool
    {
        return $this->uncollectedCod($tenantId)->where('invoice_id', $invoiceId)->exists();
    }

    public function cancelUnfundedManualAttempts(int $tenantId, int $invoiceId): void
    {
        $this->forTenant($tenantId)->where('invoice_id', $invoiceId)
            ->whereIn('provider', [Provider::BANK_TRANSFER->value, Provider::COD->value])
            ->where('status', PaymentStatusCode::AWAITING_CONFIRMATION->value)
            ->update(['status' => PaymentStatusCode::FAILED->value]);
    }

    public function cancelUnfundedBankAttempts(int $tenantId, int $invoiceId): void
    {
        $this->forTenant($tenantId)->where('invoice_id', $invoiceId)->where('provider', Provider::BANK_TRANSFER->value)
            ->where('status', PaymentStatusCode::AWAITING_CONFIRMATION->value)
            ->whereNull('proof_path')->update(['status' => PaymentStatusCode::FAILED->value]);
    }
}
