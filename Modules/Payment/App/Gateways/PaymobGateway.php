<?php

declare(strict_types=1);

namespace Modules\Payment\App\Gateways;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\DTOs\GatewayCapabilities;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * Paymob online gateway driver.
 *
 * Creates payment intents via the Paymob API, handles HMAC webhook
 * signature verification, and supports partial refunds.
 */
class PaymobGateway implements PaymentGatewayInterface
{
    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(
            kind: GatewayKind::ONLINE,
            supportsWebhook: true,
            supportsPartialRefund: true,
            requiresProof: false,
        );
    }

    public function supportedCurrencies(): array
    {
        // Paymob Egypt currently settles in EGP only.
        return ['EGP'];
    }

    public function createIntent(PaymentGateway $gateway, array $payload): array
    {
        $config = $gateway->decryptConfig();

        // Step 1: Authenticate with Paymob to get an auth token.
        $authResponse = Http::asForm()->post('https://egypt.paymob.com/api/auth/tokens', [
            'api_key' => $config['api_key'] ?? '',
        ])->throw()->json();

        $authToken = $authResponse['token'] ?? '';

        // Step 2: Register an order (payment intent) on Paymob.
        $orderResponse = Http::asJson()
            ->withHeaders(['Authorization' => "Bearer {$authToken}"])
            ->post('https://egypt.paymob.com/api/ecommerce/orders', [
                'amount_cents' => (int) bcmul((string) ($payload['amount'] ?? '0'), '100'),
                'currency' => $payload['currency'] ?? 'EGP',
                'merchant_order_id' => $payload['order_reference'] ?? '',
                'shipping_data' => $payload['shipping_data'] ?? [],
            ])->throw()->json();

        $paymobOrderId = $orderResponse['id'] ?? '';

        // Step 3: Generate a payment key for the hosted payment page.
        $billingData = $payload['billing_data'] ?? $payload['shipping_data'] ?? [];
        $paymentKeyResponse = Http::asJson()
            ->withHeaders(['Authorization' => "Bearer {$authToken}"])
            ->post('https://egypt.paymob.com/api/acceptance/payment_keys', [
                'amount_cents' => (int) bcmul((string) ($payload['amount'] ?? '0'), '100'),
                'expiration' => 3600,
                'order_id' => $paymobOrderId,
                'billing_data' => array_merge([
                    'first_name' => 'Customer',
                    'last_name' => '',
                    'email' => '',
                    'phone_number' => '',
                    'shipping_method' => 'PKG',
                    'apartment' => 'NA',
                    'floor' => 'NA',
                    'street' => 'NA',
                    'building' => 'NA',
                    'postal_code' => 'NA',
                    'city' => 'NA',
                    'country' => 'EG',
                    'state' => 'NA',
                ], $billingData),
                'integration_id' => $config['integration_id'] ?? '',
            ])->throw()->json();

        return [
            'redirect_url' => "https://portal.paymob.com/checkout/{$paymentKeyResponse['token']}",
            'provider_intent_id' => (string) $paymobOrderId,
            'client_secret_reference' => $paymentKeyResponse['token'] ?? null,
        ];
    }

    public function confirmPayment(PaymentGateway $gateway, string $providerIntentId): void
    {
        // Paymob captures are driven by webhooks, not manual confirmation.
    }

    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
    {
        $config = $gateway->decryptConfig();

        $authResponse = Http::asForm()->post('https://egypt.paymob.com/api/auth/tokens', [
            'api_key' => $config['api_key'] ?? '',
        ])->throw()->json();

        $authToken = $authResponse['token'] ?? '';

        $refundResponse = Http::asJson()
            ->withHeaders(['Authorization' => "Bearer {$authToken}"])
            ->post('https://egypt.paymob.com/api/acceptance/refunds', [
                'transaction_id' => $providerTransactionId,
                'amount_cents' => $cents,
            ])->json();

        $success = ($refundResponse['success'] ?? false) === true;

        return new RefundResult(
            successful: $success,
            providerRefundReference: $success ? (string) ($refundResponse['id'] ?? '') : null,
            status: $success ? 'refunded' : 'failed',
        );
    }

    public function verifyWebhookSignature(Request $request, string $rawBody): bool
    {
        $signature = $request->header('X-HMAC-Signature') ?? '';
        $hmacSecret = $this->getHmacSecret();

        if ($hmacSecret === '' || $signature === '') {
            return false;
        }

        $computed = hash_hmac('sha512', $rawBody, $hmacSecret);

        return hash_equals($computed, $signature);
    }

    public function handleWebhook(array $payload): array
    {
        $type = $payload['type'] ?? '';

        // Paymob event types:
        //   "TRANSACTION.SUCCESS" → payment succeeded
        //   "TRANSACTION.FAILED"  → payment failed
        //   "TRANSACTION.REFUND"  → refunded
        //   "TRANSACTION.VOID"    → voided/cancelled
        $eventType = match (true) {
            str_contains($type, 'SUCCESS') => 'payment.succeeded',
            str_contains($type, 'FAILED') => 'payment.failed',
            str_contains($type, 'REFUND') => 'payment.refunded',
            str_contains($type, 'VOID'), str_contains($type, 'CANCEL') => 'payment.cancelled',
            default => 'payment.unknown',
        };

        $obj = $payload['obj'] ?? [];

        return [
            'event_type' => $eventType,
            'provider_event_id' => (string) ($payload['id'] ?? ''),
            'provider_transaction_id' => isset($obj['id']) ? (string) $obj['id'] : null,
            'provider_intent_id' => isset($obj['order']['id']) ? (string) $obj['order']['id'] : null,
            'status' => match ($eventType) {
                'payment.succeeded' => 'succeeded',
                'payment.failed' => 'failed',
                'payment.refunded' => 'refunded',
                'payment.cancelled' => 'cancelled',
                default => 'unknown',
            },
        ];
    }

    /**
     * Resolve the HMAC secret from the current tenant's active Paymob gateway.
     * Falls back to empty string (verification will fail).
     */
    protected function getHmacSecret(): string
    {
        // The secret is resolved at ingestion time by the service layer,
        // which passes it through. This fallback reads from config for
        // cases where the controller injects it.
        return config('payment.paymob_hmac_secret', '');
    }
}
