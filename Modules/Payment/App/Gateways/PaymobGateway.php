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

    /** Inquiry must never hang a queue worker or a buyer poll. */
    private const INQUIRY_TIMEOUT_SECONDS = 5;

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
                // BE-3 item 3: the buyer returns to the tenant storefront's
                // payment-return page after the hosted page.
                ...(! empty($payload['return_url']) && is_string($payload['return_url'])
                    ? ['redirection_url' => $payload['return_url']] : []),
            ])->throw()->json();

        return [
            // BE-3 (audit L7): the classic Accept checkout URL is the
            // integration's iframe endpoint — `portal.paymob.com/checkout/…`
            // is not a documented buyer-facing address. When the tenant
            // configured its `iframe_id` the buyer lands on the proper
            // iframe URL; otherwise the portal URL stays as the fallback.
            'redirect_url' => ! empty($config['iframe_id'])
                ? self::HOSTED_ORIGIN.'/api/acceptance/iframes/'.(int) $config['iframe_id'].'?payment_token='.($paymentKeyResponse['token'] ?? '')
                : 'https://portal.paymob.com/checkout/'.($paymentKeyResponse['token'] ?? ''),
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
            ->timeout(15)
            ->post(self::HOSTED_ORIGIN.'/v1/intention/', [
                'amount' => $cents,
                'currency' => $payload['currency'],
                'payment_methods' => array_values(array_unique($methodIds)),
                ...($cards ? ['card_tokens' => $cards] : []),
                'items' => [['name' => $payload['order_reference'], 'amount' => $cents, 'quantity' => 1]],
                'billing_data' => $payload['billing_data'],
                'special_reference' => $payload['order_reference'],
                ...(! empty($payload['expiration']) ? ['expiration' => (int) $payload['expiration']] : []),
                'notification_url' => $payload['notification_url'] ?? rtrim((string) config('app.url'), '/').route('webhooks.payments.store', ['provider' => 'paymob'], false),
                // BE-3 item 3: the buyer returns to the tenant storefront's
                // payment-return page after the hosted checkout. Unknown
                // fields are ignored by the intention API; the URL is also
                // mirrored in intent/payment metadata so the storefront's
                // return page works even if the provider drops it.
                ...(! empty($payload['return_url']) && is_string($payload['return_url'])
                    ? ['redirection_url' => $payload['return_url']] : []),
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

    public function savedCardToken(PaymentGateway $gateway, string $orderId): ?string
    {
        $cards = $this->savedCardsForPreviousOrder($gateway->decryptConfig() ?? [], $orderId);

        return count($cards) === 1 ? $cards[0] : null;
    }

    /** Prepare and submit a single MOTO payment. The caller must durably claim it before invoking this method. */
    public function chargeSavedCard(PaymentGateway $gateway, array $payload, string $cardToken, callable $bindOrder): void
    {
        $config = $gateway->decryptConfig() ?? [];
        $amount = (int) bcmul($payload['amount'], '100', 0);
        $response = Http::asJson()->withToken($config['secret_key'], 'Token')->timeout(15)
            ->post(self::HOSTED_ORIGIN.'/v1/intention/', [
                'amount' => $amount, 'currency' => $payload['currency'], 'payment_methods' => [$config['integration_id']],
                'items' => [['name' => $payload['order_reference'], 'amount' => $amount, 'quantity' => 1]],
                'special_reference' => $payload['order_reference'], 'billing_data' => $payload['billing_data'],
                'notification_url' => $payload['notification_url'], 'expiration' => 900,
            ]);
        $key = $response->json('payment_keys.0.key');
        $orderId = (string) $response->json('intention_order_id');
        if (! $response->successful() || ! is_string($key) || $key === '' || ! ctype_digit($orderId)) {
            throw new \RuntimeException('Paymob could not prepare the recurring payment.');
        }
        $bindOrder($orderId);

        $result = Http::asJson()->timeout(15)->post(self::HOSTED_ORIGIN.'/api/acceptance/payments/pay', [
            'source' => ['identifier' => $cardToken, 'subtype' => 'TOKEN'],
            'payment_token' => $key,
        ]);
        if (! $result->successful()) {
            throw new \RuntimeException('Paymob recurring payment outcome is uncertain.');
        }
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

    /**
     * BE-3: real transaction inquiry. Paymob's acceptance API exposes the
     * transaction callback object itself, so the response is fed through
     * the exact same normalizer as a webhook (handleWebhook) by the caller.
     *
     * Lookups, in order:
     *  1. `GET /api/acceptance/transactions/{transaction_id}` when a provider
     *     transaction reference is already known (a callback or a previous
     *     inquiry stored it).
     *  2. `GET /api/ecommerce/orders/{order_id}` → its `transaction_id` →
     *     the same transaction retrieve. The hosted Unified Checkout
     *     intention (`provider_intent_id` = `intention_order_id`) creates an
     *     underlying Paymob order with that same id, so one order lookup
     *     serves both the legacy and the intention flow.
     *
     * Every call carries an explicit timeout and every failure — HTTP error,
     * timeout, malformed body — returns null: an inquiry failure is
     * "unknown", never "failed". All calls go through the Http facade and
     * are mockable with Http::fake().
     */
    public function lookupTransaction(PaymentGateway $gateway, ?string $providerIntentId, ?string $providerTransactionId): ?array
    {
        $config = $gateway->decryptConfig() ?? [];

        try {
            if (is_string($providerTransactionId) && $providerTransactionId !== '' && ctype_digit($providerTransactionId)) {
                $transaction = $this->retrieveTransaction($config, $providerTransactionId);
                if ($transaction !== null) {
                    return $transaction;
                }
            }

            if (is_string($providerIntentId) && $providerIntentId !== '' && ctype_digit($providerIntentId)) {
                $orderId = $this->retrieveTransactionIdForOrder($config, $providerIntentId);

                return $orderId === null ? null : $this->retrieveTransaction($config, $orderId);
            }
        } catch (ConnectionException) {
            return null;
        }

        return null;
    }

    /** @return array<string, mixed>|null The transaction callback-shaped object. */
    public function lookupOrder(PaymentGateway $gateway, string $orderId): ?array
    {
        if (! ctype_digit($orderId)) {
            return null;
        }
        $token = $this->inquiryAuthToken($gateway->decryptConfig() ?? []);
        if ($token === null) {
            return null;
        }
        $response = Http::asJson()->timeout(8)->withToken($token)->get(self::HOSTED_ORIGIN.'/api/ecommerce/orders/'.$orderId);
        $order = $response->json();

        return $response->successful() && is_array($order) && (string) ($order['id'] ?? '') === $orderId ? $order : null;
    }

    public function lookupTransactionByReference(PaymentGateway $gateway, string $reference): ?array
    {
        $token = $this->inquiryAuthToken($gateway->decryptConfig() ?? []);
        if ($token === null) {
            return null;
        }

        $response = Http::asJson()->timeout(8)->post(self::HOSTED_ORIGIN.'/api/ecommerce/orders/transaction_inquiry', [
            'auth_token' => $token,
            'merchant_order_id' => $reference,
        ]);
        $transaction = $response->json();

        return $response->successful() && self::isTransactionShape($transaction)
            && data_get($transaction, 'order.merchant_order_id') === $reference ? $transaction : null;
    }

    private function retrieveTransaction(array $config, string $transactionId): ?array
    {
        $authToken = $this->inquiryAuthToken($config);
        if ($authToken === null) {
            return null;
        }

        $response = Http::asJson()
            ->timeout(self::INQUIRY_TIMEOUT_SECONDS)
            ->withHeaders(['Authorization' => "Bearer {$authToken}"])
            ->get(self::HOSTED_ORIGIN.'/api/acceptance/transactions/'.$transactionId);
        if (! $response->successful()) {
            return null;
        }

        $transaction = $response->json();

        return self::isTransactionShape($transaction) ? $transaction : null;
    }

    /** @return string|null The provider transaction id recorded on the Paymob order. */
    private function retrieveTransactionIdForOrder(array $config, string $orderId): ?string
    {
        $authToken = $this->inquiryAuthToken($config);
        if ($authToken === null) {
            return null;
        }

        $response = Http::asJson()
            ->timeout(self::INQUIRY_TIMEOUT_SECONDS)
            ->withHeaders(['Authorization' => "Bearer {$authToken}"])
            ->get(self::HOSTED_ORIGIN.'/api/ecommerce/orders/'.$orderId);
        if (! $response->successful()) {
            return null;
        }

        $transactionId = $response->json('transaction_id');

        return is_int($transactionId) || (is_string($transactionId) && ctype_digit($transactionId))
            ? (string) $transactionId
            : null;
    }

    private function inquiryAuthToken(array $config): ?string
    {
        $apiKey = $config['api_key'] ?? '';
        if (! is_string($apiKey) || $apiKey === '') {
            return null;
        }

        $auth = Http::asJson()
            ->timeout(self::INQUIRY_TIMEOUT_SECONDS)
            ->post(self::HOSTED_ORIGIN.'/api/auth/tokens', ['api_key' => $apiKey]);
        if (! $auth->successful()) {
            return null;
        }

        $token = $auth->json('token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * A response body is only fed into the normalizer when it genuinely is
     * a transaction callback object. Anything else (an HTML error page, an
     * error envelope) must stay "unknown" — the normalizer's default for an
     * object without outcome flags would be "failed", which an inquiry must
     * never claim.
     */
    public static function isTransactionShape(mixed $transaction): bool
    {
        return is_array($transaction)
            && isset($transaction['id'])
            && (is_int($transaction['id']) || (is_string($transaction['id']) && ctype_digit($transaction['id'])))
            && self::hasValidOutcome($transaction);
    }

    private static function hasValidOutcome(array $transaction): bool
    {
        if (! isset($transaction['success'])) {
            return false;
        }
        foreach (['success', 'pending', 'is_auth', 'is_capture', 'is_void', 'is_voided', 'is_refund', 'is_refunded'] as $flag) {
            if (array_key_exists($flag, $transaction)
                && ! in_array($transaction[$flag], [true, false, 1, 0, '1', '0', 'true', 'false'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * BE-4 refund inquiry. Paymob exposes a refund as a child transaction
     * with its own id (stored as `refunds.provider_refund_id`), so the
     * refund status is read back with the same transaction-retrieve endpoint
     * the payment inquiry uses.
     *
     * Interpretation of the child transaction object:
     *  - `is_refund` (or `is_refunded` on a child of the capture) + success
     *    + not pending → executed, reference = the child transaction id.
     *  - `is_refund` + success=false + not pending → definitively not
     *    executed (the provider accepted then rejected the refund).
     *  - Anything else (pending, unknown shape, HTTP error, timeout,
     *    missing reference to look up, amount mismatch) → null = unknown.
     *
     * All calls go through the Http facade and are mockable with Http::fake().
     */
    public function lookupRefund(PaymentGateway $gateway, ?string $providerTransactionId, ?string $providerRefundId, int $cents): ?array
    {
        // Without a stored provider refund reference there is no child
        // transaction to identify, and reading the parent can only ever say
        // "some money moved" — never whether THIS attempt executed. Stay unknown.
        if (! is_string($providerRefundId) || $providerRefundId === '' || ! ctype_digit($providerRefundId) || $cents <= 0) {
            return null;
        }

        $config = $gateway->decryptConfig() ?? [];

        try {
            $transaction = $this->retrieveTransaction($config, $providerRefundId);
        } catch (ConnectionException) {
            return null;
        }

        if ($transaction === null || ! self::isTransactionShape($transaction)
            || (string) $transaction['id'] !== $providerRefundId) {
            return null;
        }

        // An unidentified amount cannot establish the outcome of this leg.
        if (! self::matchesRefundAmount($transaction['amount_cents'] ?? null, $cents)) {
            return null;
        }

        $pending = filter_var($transaction['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($pending) {
            return null;
        }

        $isRefundChild = filter_var($transaction['is_refund'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || (filter_var($transaction['is_refunded'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && filter_var($transaction['has_parent_transaction'] ?? false, FILTER_VALIDATE_BOOLEAN));
        if (! $isRefundChild) {
            return null;
        }

        $success = filter_var($transaction['success'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $success) {
            return ['status' => 'not_executed'];
        }

        return ['status' => 'executed', 'provider_refund_id' => (string) $transaction['id']];
    }

    private static function matchesRefundAmount(mixed $amount, int $cents): bool
    {
        return (is_int($amount) || (is_string($amount) && ctype_digit($amount)))
            && (int) $amount === $cents;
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

        // Only a definitive decline releases the amount for replacement.
        // A provider may already have moved funds despite a broken response.
        if (! is_array($refundResponse) || ! is_bool($refundResponse['success'] ?? null)
            || ! self::hasValidOutcome($refundResponse)
            || (array_key_exists('amount_cents', $refundResponse) && ! self::matchesRefundAmount($refundResponse['amount_cents'], $cents))) {
            return new RefundResult(successful: false, status: 'unknown');
        }

        $pending = filter_var($refundResponse['pending'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $pending && ! $refundResponse['success']) {
            return new RefundResult(successful: false, status: 'failed');
        }

        $id = $refundResponse['id'] ?? null;
        if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id) || (int) $id < 1) {
            return new RefundResult(successful: false, status: 'unknown');
        }

        return new RefundResult(
            successful: ! $pending,
            providerRefundReference: (string) $id,
            status: $pending ? 'pending' : 'refunded',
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
        // BE-3 item 4 (M2): Paymob refund CHILD transactions carry their own
        // `is_refund` boolean (next to the parent-level `is_refunded`), and
        // void children carry `is_void` next to `is_voided`. Both child
        // flags route to the refund/void handling instead of being
        // misread as a capture/decline of the original payment.
        $childRefund = filter_var($obj['is_refund'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isVoided = filter_var($obj['is_voided'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $childVoid = filter_var($obj['is_void'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasParent = filter_var($obj['has_parent_transaction'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isRefundEvent = $isRefunded || $childRefund;
        $isVoidEvent = $isVoided || $childVoid;

        $status = match (true) {
            ! self::hasValidOutcome($obj) => 'unknown',
            $isRefundEvent && $pending => 'unknown',
            $isRefundEvent && ! $success => 'failed',
            $isRefundEvent => 'refunded',
            $isVoidEvent => 'cancelled',
            $success && ! $pending => 'succeeded',
            $pending => 'unknown',
            default => 'failed',
        };

        $eventType = match ($status) {
            'succeeded' => 'payment.succeeded',
            'failed' => $isRefundEvent ? 'refund.failed' : 'payment.failed',
            'refunded' => 'payment.refunded',
            'cancelled' => 'payment.cancelled',
            default => $isRefundEvent ? 'refund.pending' : 'payment.unknown',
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
            // transaction can identify a specific refund on that payment: a
            // child refund leg (is_refund, or is_refunded on a child of the
            // captured transaction) names its own transaction id as the
            // provider refund reference.
            'provider_refund_id' => $transactionId !== '' && ($childRefund || ($isRefunded && $hasParent))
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
