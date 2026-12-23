<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Illuminate\Http\Client\ConnectionException;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;

/**
 * BE-3: real Paymob transaction inquiry behind the reconciliation lookup
 * interface — replaces the always-null UnsupportedProviderReconciliationEvidence
 * binding for the payment area.
 *
 * An inconclusive lookup (no gateway config, HTTP failure, timeout, unknown
 * reference, or a body that is not a transaction object) returns null, which
 * every caller treats as "unknown" — never as "failed".
 */
final class PaymobProviderReconciliationEvidence implements ProviderReconciliationEvidenceInterface
{
    public function __construct(
        private readonly PaymentGatewayRepository $gateways,
    ) {}

    public function lookup(ReconciliationCase $case, ?string $reference): ?ProviderObservation
    {
        if (PaymentGatewayProvider::tryFrom((string) $case->provider) !== PaymentGatewayProvider::PAYMOB) {
            return null;
        }

        $tenantId = (int) $case->tenant_id;
        $gateway = $this->gateways->findByProvider($tenantId, PaymentGatewayProvider::PAYMOB);
        if (! $gateway instanceof PaymentGateway) {
            return null;
        }

        $intent = $case->payment_intent_id !== null
            ? PaymentIntent::query()->where('tenant_id', $tenantId)->find($case->payment_intent_id)
            : null;
        if ($intent === null && $case->payment_id !== null) {
            $intent = Payment::query()->where('tenant_id', $tenantId)->find($case->payment_id)?->paymentIntent;
        }
        if ($intent === null) {
            return null;
        }

        $payment = $case->payment_id !== null
            ? Payment::query()->where('tenant_id', $tenantId)->find($case->payment_id)
            : null;

        /** @var PaymentGatewayInterface $driver */
        $driver = app('payment-gateway.paymob');
        $attempt = $intent->metadata['merchant_attempt_reference'] ?? null;
        if ($driver instanceof TestPaymobGateway || ($intent->metadata['is_test'] ?? false)
            || ($intent->metadata['provider_binding_fingerprint'] ?? null) !== ProviderBinding::fingerprint($gateway)) {
            return null;
        }
        if ($intent->provider_intent_id === null) {
            // A lost provider response leaves only our original operation reference.
            // Never infer that an operator-supplied transaction belongs to this intent.
            if (! $driver instanceof PaymobGateway || ! is_string($attempt) || $attempt === '') {
                return null;
            }
            try {
                $transaction = $driver->lookupTransactionByReference($gateway, $attempt);
            } catch (ConnectionException) {
                return null;
            }
        } else {
            $transaction = $driver->lookupTransaction($gateway, $intent->provider_intent_id,
                $payment?->provider_transaction_id ?? $reference);
        }
        if (! PaymobGateway::isTransactionShape($transaction)) {
            return null;
        }

        $normalized = $driver->handleWebhook(['obj' => $transaction]);
        // An authorized-but-not-captured intention is still "unknown".
        if (filter_var(data_get($transaction, 'is_auth'), FILTER_VALIDATE_BOOLEAN)
            && ! filter_var(data_get($transaction, 'is_capture'), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $status = match ($normalized['status'] ?? null) {
            'succeeded' => 'captured',
            'failed' => 'declined',
            'cancelled' => 'cancelled',
            default => null,
        };
        if ($status === null || empty($normalized['provider_intent_id']) || ! isset($normalized['amount'])
            || str_starts_with($normalized['event_type'] ?? '', 'refund.')
            || ($status === 'captured' && empty($normalized['provider_transaction_id']))) {
            return null;
        }

        return new ProviderObservation(
            evidenceId: 'paymob-txn:'.($normalized['provider_transaction_id'] ?? $intent->provider_intent_id),
            tenantId: $tenantId,
            provider: PaymentGatewayProvider::PAYMOB->value,
            bindingFingerprint: ProviderBinding::fingerprint($gateway),
            isTest: ($intent->metadata['is_test'] ?? false) === true,
            status: $status,
            amount: (string) $normalized['amount'],
            currency: (string) ($normalized['currency'] ?? ''),
            providerIntentId: $normalized['provider_intent_id'],
            providerTransactionId: $normalized['provider_transaction_id'] ?? null,
            merchantAttemptReference: data_get($transaction, 'order.merchant_order_id'),
        );
    }
}
