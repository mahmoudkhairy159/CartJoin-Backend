<?php

declare(strict_types=1);

namespace Modules\Payment\App\Gateways;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Models\PaymentGateway;

/** Local simulation only. It never contacts Paymob or accepts public callbacks. */
final class TestPaymobGateway extends PaymobGateway
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('payment.test_adapter_enabled');
    }

    private function guard(?string $reference = null): void
    {
        if (! self::enabled() || ($reference !== null && ! str_starts_with($reference, 'CJTEST-'))) {
            throw ValidationException::withMessages(['payment' => __('payment::app.test.unavailable')]);
        }
    }

    public function createIntent(PaymentGateway $gateway, array $payload): array
    {
        $this->guard();

        return ['redirect_url' => null, 'provider_intent_id' => 'CJTEST-'.Str::uuid(), 'client_secret_reference' => null, 'is_test' => true];
    }

    public function confirmPayment(PaymentGateway $gateway, string $providerIntentId): void
    {
        $this->guard($providerIntentId);
    }

    public function refund(PaymentGateway $gateway, string $providerTransactionId, int $cents, string $idempotencyKey): RefundResult
    {
        $this->guard($providerTransactionId);
        if ($cents <= 0) {
            throw new \InvalidArgumentException('Refund amount must be positive.');
        }

        return new RefundResult(true, 'CJTEST-REFUND-'.hash('sha256', $gateway->tenant_id.':'.$providerTransactionId.':'.$idempotencyKey), 'succeeded');
    }

    public function verifyWebhookSignature(PaymentGateway $gateway, Request $request, string $rawBody): bool
    {
        return false;
    }

    public function lookupTransaction(PaymentGateway $gateway, ?string $providerIntentId, ?string $providerTransactionId): ?array
    {
        // The simulator never contacts Paymob, so an inquiry is always "unknown".
        return null;
    }

    public function lookupOrder(PaymentGateway $gateway, string $orderId): ?array
    {
        return null;
    }

    public function lookupTransactionByReference(PaymentGateway $gateway, string $reference): ?array
    {
        return null;
    }

    public function savedCardToken(PaymentGateway $gateway, string $orderId): ?string
    {
        return null;
    }

    public function chargeSavedCard(PaymentGateway $gateway, array $payload, string $cardToken, callable $bindOrder): void
    {
        throw ValidationException::withMessages(['payment' => __('payment::app.test.unavailable')]);
    }

    public function lookupRefund(PaymentGateway $gateway, ?string $providerTransactionId, ?string $providerRefundId, int $cents): ?array
    {
        // The simulator never contacts Paymob, so a refund inquiry is always "unknown".
        return null;
    }
}
