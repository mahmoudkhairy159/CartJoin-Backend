<?php

declare(strict_types=1);

namespace Modules\Payment\App\Gateways;

use Illuminate\Http\Request;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * System-credit gateway driver for zero-total orders.
 *
 * Never persisted as a payment_gateways row. The PaymentService creates
 * a `system_credit` payment directly when grand_total = 0.00. This driver
 * exists to satisfy the interface contract and capabilities() pattern.
 */
class SystemCreditGateway implements PaymentGatewayInterface
{
    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(
            kind: GatewayKind::MANUAL,
            supportsWebhook: false,
            supportsPartialRefund: false,
            requiresProof: false,
        );
    }

    public function supportedCurrencies(): array
    {
        // System credit is currency-agnostic (used for zero-total orders).
        return [];
    }

    public function createIntent(PaymentGateway $gateway, array $payload): array
    {
        return [
            'redirect_url' => null,
            'provider_intent_id' => null,
            'client_secret_reference' => null,
        ];
    }

    public function confirmPayment(PaymentGateway $gateway, string $providerIntentId): void
    {
        // System credit requires no provider interaction.
    }

    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
    {
        // System credit refunds are purely internal.
        return new RefundResult(
            successful: true,
            providerRefundReference: null,
            status: 'refunded',
        );
    }

    public function verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool
    {
        return false;
    }

    public function handleWebhook(array $payload): array
    {
        return [];
    }

    public function lookupTransaction(PaymentGateway $gateway, ?string $providerIntentId, ?string $providerTransactionId): ?array
    {
        // Manual gateways settle offline — there is no provider to inquire.
        return null;
    }

    public function lookupRefund(PaymentGateway $gateway, ?string $providerTransactionId, ?string $providerRefundId, int $cents): ?array
    {
        // System credit refunds are purely internal — there is no provider to inquire.
        return null;
    }
}
