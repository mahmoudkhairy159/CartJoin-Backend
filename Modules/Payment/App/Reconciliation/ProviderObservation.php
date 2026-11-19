<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

/** A normalized observation returned by a trusted, account-bound read adapter. */
final readonly class ProviderObservation
{
    public function __construct(
        public string $evidenceId,
        public int $tenantId,
        public string $provider,
        public string $bindingFingerprint,
        public bool $isTest,
        public string $status,
        public string $amount,
        public string $currency,
        public ?string $providerIntentId = null,
        public ?string $providerTransactionId = null,
        public ?string $merchantAttemptReference = null,
        public ?string $providerRefundId = null,
        public ?string $refundAttemptKey = null,
    ) {}

    public function receipt(): array
    {
        return [
            'provider' => $this->provider,
            'account_binding' => $this->bindingFingerprint,
            'is_test' => $this->isTest,
            'outcome' => $this->status,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'observation_digest' => hash('sha256', $this->evidenceId),
            'operation_digest' => hash('sha256', json_encode([
                $this->providerIntentId, $this->providerTransactionId, $this->merchantAttemptReference,
                $this->providerRefundId, $this->refundAttemptKey,
            ], JSON_THROW_ON_ERROR)),
        ];
    }
}
