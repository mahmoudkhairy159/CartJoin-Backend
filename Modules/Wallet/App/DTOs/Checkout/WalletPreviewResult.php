<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Preview result — side-effect-free (T037).
 */
final readonly class WalletPreviewResult
{
    public function __construct(
        public bool $eligible,
        public string $requestedAmount,
        public string $maximumWalletAmount,
        public string $walletAmount,
        public string $externalRemainder,
        public int $currencyId,
        public string $policyChecksum,
        public array $reasonCodes = [],
    ) {}

    public function toArray(): array
    {
        return [
            'eligible' => $this->eligible,
            'requested_amount' => $this->requestedAmount,
            'maximum_wallet_amount' => $this->maximumWalletAmount,
            'wallet_amount' => $this->walletAmount,
            'external_remainder' => $this->externalRemainder,
            'currency_id' => $this->currencyId,
            'policy_checksum' => $this->policyChecksum,
            'reason_codes' => $this->reasonCodes,
        ];
    }
}
