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
 * Cash-on-delivery gateway driver.
 *
 * Manual kind — no provider API call, no webhook, no proof required.
 * The tenant admin confirms capture via the approve endpoint.
 */
class CodGateway implements PaymentGatewayInterface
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
        // COD accepts any currency — settlement is physical cash.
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
        // COD has no provider-side confirmation — capture is admin-driven.
    }

    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
    {
        // COD refunds are settled out-of-band (cash return to customer).
        return new RefundResult(
            successful: true,
            providerRefundReference: null,
            status: 'manual_pending',
        );
    }

    public function verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool
    {
        // Manual gateways have no webhook endpoint.
        return false;
    }

    public function handleWebhook(array $payload): array
    {
        // Manual gateways have no webhook endpoint.
        return [];
    }

    public function lookupTransaction(PaymentGateway $gateway, ?string $providerIntentId, ?string $providerTransactionId): ?array
    {
        // Manual gateways settle offline — there is no provider to inquire.
        return null;
    }

    public function lookupRefund(PaymentGateway $gateway, ?string $providerTransactionId, ?string $providerRefundId, int $cents): ?array
    {
        // Manual gateways settle offline — there is no provider to inquire.
        return null;
    }
}
