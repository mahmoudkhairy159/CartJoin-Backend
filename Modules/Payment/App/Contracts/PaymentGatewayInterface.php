<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Http\Request;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * Per-provider gateway driver contract.
 *
 * One implementation per provider (Cod, BankTransfer, Paymob, …).
 * Resolved by the service layer through a named container binding.
 */
interface PaymentGatewayInterface
{
    /**
     * Declare what this driver supports.
     */
    public function capabilities(): GatewayCapabilities;

    /**
     * ISO 4217 currency codes this driver accepts.
     *
     * An empty array means "accepts any currency" (manual gateways).
     * Online gateways return a constrained whitelist (e.g. Paymob: ['EGP']).
     *
     * @return string[]
     */
    public function supportedCurrencies(): array;

    /**
     * Create a provider-side payment intent.
     *
     * @return array{redirect_url: ?string, provider_intent_id: ?string, client_secret_reference: ?string}
     */
    public function createIntent(PaymentGateway $gateway, array $payload): array;

    /**
     * Confirm / capture a payment on the provider side.
     */
    public function confirmPayment(PaymentGateway $gateway, string $providerIntentId): void;

    /**
     * Attempt a refund on the provider side.
     */
    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult;

    /**
     * Verify the webhook request signature.
     *
     * The gateway row is required because credentials are per tenant
     * (payment.md § Resolved decisions #2) — the shared secret lives in
     * that tenant's encrypted `config`, never in a platform-wide config key.
     */
    public function verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool;

    /**
     * Normalize a webhook payload into the platform shape.
     *
     * `refunded_amount` is a decimal string and only present on refund events
     * from drivers that support partial refunds; null means "assume full".
     *
     * @return array{event_type: string, provider_event_id: string, provider_transaction_id: ?string, provider_intent_id: ?string, refunded_amount: ?string, status: string}
     */
    public function handleWebhook(array $payload): array;

    /**
     * Provider-side transaction inquiry (BE-3): read the current outcome of
     * a hosted attempt directly from the provider, using the tenant's own
     * encrypted gateway credentials.
     *
     * Returns the raw provider transaction object in the same `obj` shape
     * the webhook callback carries (so callers can normalize it with
     * handleWebhook()), or null when the provider cannot be reached, the
     * reference is unknown, or the driver does not support inquiry.
     * A null result ALWAYS means "unknown" — never "failed".
     */
    public function lookupTransaction(PaymentGateway $gateway, ?string $providerIntentId, ?string $providerTransactionId): ?array;

    /**
     * Provider-side refund inquiry (BE-4): read the current outcome of one
     * refund attempt directly from the provider, using the tenant's own
     * encrypted gateway credentials.
     *
     * @param  string|null  $providerTransactionId  The captured (parent) provider transaction.
     * @param  string|null  $providerRefundId  The provider refund reference, when known.
     * @param  int  $cents  The refunded amount in minor units.
     * @return array{status: string, provider_refund_id?: string}|null
     *                                                                 `['status' => 'executed', 'provider_refund_id' => ...]` when the
     *                                                                 provider confirms the refund moved; `['status' => 'not_executed']`
     *                                                                 when the provider definitively reports the refund never executed;
     *                                                                 null when unknown (unreachable, unidentifiable reference,
     *                                                                 unsupported driver). Null ALWAYS means "unknown" — never "failed".
     */
    public function lookupRefund(PaymentGateway $gateway, ?string $providerTransactionId, ?string $providerRefundId, int $cents): ?array;
}
