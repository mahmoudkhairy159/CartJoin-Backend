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
 * Bank-transfer gateway driver.
 *
 * Manual kind — no provider API call, no webhook. Requires proof upload
 * from the customer. The tenant admin confirms capture via the approve
 * endpoint after verifying the proof.
 */
class BankTransferGateway implements PaymentGatewayInterface
{
    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(
            kind: GatewayKind::MANUAL,
            supportsWebhook: false,
            supportsPartialRefund: false,
            requiresProof: true,
        );
    }

    public function supportedCurrencies(): array
    {
        // Bank transfer accepts any currency — the tenant reconciles manually.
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
        // Bank transfer has no provider-side confirmation.
    }

    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
    {
        // Bank transfer refunds are settled out-of-band.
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
