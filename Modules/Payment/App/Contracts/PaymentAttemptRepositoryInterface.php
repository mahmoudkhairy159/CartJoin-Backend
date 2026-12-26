<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentGatewayProvider as Provider;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;

interface PaymentAttemptRepositoryInterface
{
    public function paymentForCase(int $tenantId, int $paymentId): ?Payment;

    public function lockPayment(int $tenantId, int $paymentId): ?Payment;

    public function lockPaymentOrFail(int $tenantId, int $paymentId): Payment;

    public function hasCapture(int $tenantId, int $invoiceId, ?int $exceptPaymentId = null): bool;

    public function hasOpenAttempt(int $tenantId, int $invoiceId): bool;

    public function hasExpiredAttempt(int $tenantId, int $invoiceId): bool;

    public function hasOpenPaymobPayment(int $tenantId): bool;

    public function hasGatewayHistory(int $tenantId, Provider $provider): bool;

    public function transactionMatches(string $provider, string $reference): Collection;

    public function intentMatches(PaymentIntent $intent, bool $lock = false): Collection;

    public function hasPaymentForIntent(PaymentIntent $intent): bool;

    public function publishRecovered(PaymentIntent $intent, Provider $provider, ?bool $isTest = null): Payment;

    public function forInquiry(int $paymentId): ?Payment;

    public function stalePaymentIds(int $tenantId, int $inquiryLimit): array;

    public function latestPendingOnline(int $tenantId, int $invoiceId): ?Payment;

    public function latestSystemCredit(int $tenantId, int $invoiceId): ?Payment;

    public function orderHasSystemCredit(int $tenantId, int $orderId): bool;

    public function hasUnresolvedPayment(int $tenantId, int $invoiceId): bool;

    public function unresolvedInvoiceIds(int $tenantId, array $invoiceIds): array;

    public function hasUnresolvedOrderPayment(int $tenantId, int $orderId): bool;

    public function orderHasCapture(Order $order): bool;

    public function hasLegacyCapture(int $tenantId, int $invoiceId): bool;

    public function hasUnresolvedLegacyPayment(int $tenantId, int $invoiceId): bool;

    public function uncollectedCodInvoiceIds(int $tenantId, array $invoiceIds): array;

    public function lockUncollectedCod(int $tenantId, int $invoiceId): ?Payment;

    public function hasUncollectedCod(int $tenantId, int $invoiceId): bool;

    public function cancelUnfundedManualAttempts(int $tenantId, int $invoiceId): void;

    public function cancelUnfundedBankAttempts(int $tenantId, int $invoiceId): void;
}
