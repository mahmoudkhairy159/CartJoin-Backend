<?php

declare(strict_types=1);

namespace Modules\Payment\App\Gateways;

use Illuminate\Http\Client\ConnectionException;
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
    private const HOSTED_ORIGIN = 'https://accept.paymob.com';

    public const HOSTED_METHODS = [
        'valu_integration_id' => 'valU',
        'sympl_integration_id' => 'Sympl',
        'apple_pay_integration_id' => 'Apple Pay',
    ];

    public static function hostedMethods(array $config): array
    {
        return array_filter(self::HOSTED_METHODS, static fn (string $key): bool => ! empty($config[$key]), ARRAY_FILTER_USE_KEY);
    }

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

        $methods = self::hostedMethods($config ?? []);
        if ($methods !== [] || (! empty($config['public_key']) && ! empty($config['secret_key']))) {
            return $this->createHostedIntent($config, $methods, $payload);
        }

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

    private function createHostedIntent(array $config, array $methods, array $payload): array
    {
        $enabledIds = ! empty($payload['apple_pay']) ? ['apple_pay_integration_id' => true] : $methods + ['integration_id' => true];
        $methodIds = array_map('intval', array_intersect_key($config, $enabledIds));
        $cents = (int) bcmul((string) $payload['amount'], '100', 0);
        $cards = $this->savedCardsForPreviousOrder($config, $payload['previous_provider_order'] ?? null);
        $response = Http::asJson()->withToken($config['secret_key'], 'Token')
            ->post(self::HOSTED_ORIGIN.'/v1/intention/', [
                'amount' => $cents,
                'currency' => $payload['currency'],
                'payment_methods' => array_values(array_unique($methodIds)),
                ...($cards ? ['card_tokens' => $cards] : []),
                'items' => [['name' => $payload['order_reference'], 'amount' => $cents, 'quantity' => 1]],
                'billing_data' => $payload['billing_data'],
                'special_reference' => $payload['order_reference'],
                'notification_url' => rtrim((string) config('app.url'), '/').route('webhooks.payments.store', ['provider' => 'paymob'], false),
            ]);
        // Provider errors may echo billing data or tokens. Keep them out of logs.
        if (! $response->successful() || ! $response->json('intention_order_id') || ! $response->json('client_secret')) {
            throw new \RuntimeException('Paymob could not create the hosted checkout.');
        }
        $query = http_build_query([
            'publicKey' => $config['public_key'],
            'clientSecret' => $response->json('client_secret'),
        ], '', '&', PHP_QUERY_RFC3986);

        return [
            'redirect_url' => self::HOSTED_ORIGIN.'/unifiedcheckout/?'.$query,
            'provider_intent_id' => (string) $response->json('intention_order_id'),
            'client_secret_reference' => null,
        ];
    }

    /** Retrieve only cards the customer chose to save in the provider's checkout. */
    private function savedCardsForPreviousOrder(array $config, ?string $orderId): array
    {
        if (! $orderId || ! ctype_digit($orderId)) {
            return [];
        }

        try {
            $auth = Http::asJson()->timeout(3)->post(self::HOSTED_ORIGIN.'/api/auth/tokens', [
                'api_key' => $config['api_key'],
            ]);
            if (! $auth->successful() || ! is_string($auth->json('token'))) {
                return [];
            }
            $result = Http::asJson()->timeout(3)->post(self::HOSTED_ORIGIN.'/api/acceptance/order_card_tokens', [
                'auth_token' => $auth->json('token'),
                'order_id' => $orderId,
            ]);
            if (! $result->successful()) {
                return [];
            }

            $cards = [];
            $body = $result->json();
            foreach (is_array($body) ? $body : [] as $entry) {
                $obj = $entry['obj'] ?? [];
                if (($entry['type'] ?? null) === 'TOKEN' && (string) ($obj['order_id'] ?? '') === $orderId
                    && is_string($obj['token'] ?? null) && $obj['token'] !== '') {
                    $cards[] = $obj['token'];
                }
            }

            return array_slice(array_values(array_unique($cards)), 0, 3);
        } catch (ConnectionException) {
            return [];
        }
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
        $success = filter_var($obj['success'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $pending = filter_var($obj['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isRefunded = filter_var($obj['is_refunded'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isVoided = filter_var($obj['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasParent = filter_var($obj['has_parent_transaction'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $status = match (true) {
            $isRefunded && $pending => 'unknown',
            $isRefunded && ! $success => 'failed',
            $isRefunded => 'refunded',
            $isVoided => 'cancelled',
            $success && ! $pending => 'succeeded',
            $pending => 'unknown',
            default => 'failed',
        };

        $eventType = match ($status) {
            'succeeded' => 'payment.succeeded',
            'failed' => $isRefunded ? 'refund.failed' : 'payment.failed',
            'refunded' => 'payment.refunded',
            'cancelled' => 'payment.cancelled',
            default => $isRefunded ? 'refund.pending' : 'payment.unknown',
        };

        // Paymob reports money in integer cents; the platform stores decimals.
        $cents = $obj['amount_cents'] ?? null;
        $amount = (is_int($cents) || (is_string($cents) && ctype_digit($cents))) && $cents >= 0
            ? bcdiv((string) $cents, '100', 2)
            : null;

        // The callback has no separate envelope/event ID — the transaction
        // ID (obj.id) is the authoritative, unique reference for this event.
        $transactionId = isset($obj['id']) ? (string) $obj['id'] : '';

        return [
            'event_type' => $eventType,
            'provider_event_id' => $transactionId,
            'provider_transaction_id' => $transactionId !== '' ? $transactionId : null,
            'provider_intent_id' => isset($obj['order']['id']) ? (string) $obj['order']['id'] : null,
            // The original payment may also be marked refunded. Only a child
            // transaction can identify a specific refund on that payment.
            'provider_refund_id' => $isRefunded && $hasParent && $transactionId !== ''
                ? $transactionId : null,
            'amount' => $amount,
            'currency' => is_string($obj['currency'] ?? null) ? strtoupper($obj['currency']) : null,
            'refunded_amount' => $status === 'refunded' ? $amount : null,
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
