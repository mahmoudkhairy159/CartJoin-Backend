<?php

declare(strict_types=1);

namespace Modules\Payment\App\Gateways;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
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
        if (str_starts_with($providerTransactionId, 'CJTEST-')) {
            throw ValidationException::withMessages(['payment' => __('payment::app.test.unavailable')]);
        }

        $config = $gateway->decryptConfig();

        $authResponse = Http::asForm()->post('https://egypt.paymob.com/api/auth/tokens', [
            'api_key' => $config['api_key'] ?? '',
        ])->throw()->json();

        $authToken = $authResponse['token'] ?? '';

        // The idempotency key is forwarded as a header so a transport-level
        // retry of the exact same HTTP call is recognizable server-side if
        // Paymob's account/API version honors it; it is NOT a substitute for
        // reconciling against `refund.dispatch_failed` events, since Paymob's
        // public refund endpoint does not document a request-level
        // idempotency token (BUG-012 open question).
        $refundResponse = Http::asJson()
            ->withHeaders([
                'Authorization' => "Bearer {$authToken}",
                'Idempotency-Key' => $idempotencyKey,
            ])
            ->post('https://egypt.paymob.com/api/acceptance/refunds', [
                'transaction_id' => $providerTransactionId,
                'amount_cents' => $cents,
            ])
            // A non-2xx here means the outcome is genuinely uncertain (may
            // have already moved money) — it must surface as an exception so
            // the caller treats it as "needs reconciliation", never as an
            // ordinary declined refund (BUG-012).
            ->throw()
            ->json();

        $success = ($refundResponse['success'] ?? false) === true;

        return new RefundResult(
            successful: $success,
            providerRefundReference: $success ? (string) ($refundResponse['id'] ?? '') : null,
            status: $success ? 'refunded' : 'failed',
        );
    }

    /**
     * Paymob's documented transaction-callback HMAC field order. The HMAC is
     * computed over the concatenation of these `obj` fields' string values —
     * NOT the raw request body (BUG-003). Booleans serialize as the literal
     * strings "true"/"false"; a missing/null field serializes as "".
     *
     * @see https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback
     */
    protected const HMAC_FIELDS = [
        'amount_cents',
        'created_at',
        'currency',
        'error_occured',
        'has_parent_transaction',
        'id',
        'integration_id',
        'is_3d_secure',
        'is_auth',
        'is_capture',
        'is_refunded',
        'is_standalone_payment',
        'is_voided',
        'order.id',
        'owner',
        'pending',
        'source_data.pan',
        'source_data.sub_type',
        'source_data.type',
        'success',
    ];

    public function verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool
    {
        // Paymob sends the HMAC as an `hmac` query parameter; some integrations
        // also mirror it in a header. Accept either, prefer the query param.
        $signature = (string) ($request->query('hmac') ?? $request->header('X-HMAC-Signature') ?? '');
        $hmacSecret = $this->getHmacSecret($gateway);

        if ($hmacSecret === '' || $signature === '') {
            return false;
        }

        $obj = $request->json('obj', []);
        $concatenated = $this->concatenateHmacFields(is_array($obj) ? $obj : []);
        $computed = hash_hmac('sha512', $concatenated, $hmacSecret);

        return hash_equals($computed, strtolower($signature));
    }

    /**
     * Build the exact byte sequence Paymob signs: each HMAC_FIELDS value, in
     * order, concatenated with no separator.
     */
    protected function concatenateHmacFields(array $obj): string
    {
        $value = '';

        foreach (self::HMAC_FIELDS as $field) {
            $value .= $this->stringifyHmacField(data_get($obj, $field));
        }

        return $value;
    }

    protected function stringifyHmacField(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) ($value ?? '');
    }

    public function handleWebhook(array $payload): array
    {
        $obj = $payload['obj'] ?? [];

        // Paymob's transaction callback carries outcome as boolean flags on
        // `obj`, not a synthetic top-level event-type string (BUG-003).
        $success = (bool) ($obj['success'] ?? false);
        $pending = (bool) ($obj['pending'] ?? false);
        $isRefunded = (bool) ($obj['is_refunded'] ?? false);
        $isVoided = (bool) ($obj['is_voided'] ?? false);

        $status = match (true) {
            $isRefunded => 'refunded',
            $isVoided => 'cancelled',
            $success && ! $pending => 'succeeded',
            $pending => 'unknown',
            default => 'failed',
        };

        $eventType = match ($status) {
            'succeeded' => 'payment.succeeded',
            'failed' => 'payment.failed',
            'refunded' => 'payment.refunded',
            'cancelled' => 'payment.cancelled',
            default => 'payment.unknown',
        };

        // Paymob reports money in integer cents; the platform stores decimals.
        $refundedAmount = ($status === 'refunded' && isset($obj['amount_cents']))
            ? bcdiv((string) $obj['amount_cents'], '100', 2)
            : null;

        // The callback has no separate envelope/event ID — the transaction
        // ID (obj.id) is the authoritative, unique reference for this event.
        $transactionId = isset($obj['id']) ? (string) $obj['id'] : '';

        return [
            'event_type' => $eventType,
            'provider_event_id' => $transactionId,
            'provider_transaction_id' => $transactionId !== '' ? $transactionId : null,
            'provider_intent_id' => isset($obj['order']['id']) ? (string) $obj['order']['id'] : null,
            'refunded_amount' => $refundedAmount,
            'status' => $status,
        ];
    }

    /**
     * Resolve the HMAC secret from the tenant's own encrypted gateway config.
     *
     * Gateway accounts are per tenant, so a platform-wide config key would
     * verify every tenant's webhooks against one merchant's secret. Returns
     * an empty string when unconfigured, which makes verification fail closed.
     */
    protected function getHmacSecret(PaymentGateway $gateway): string
    {
        return (string) ($gateway->decryptConfig()['hmac_secret'] ?? '');
    }
}
