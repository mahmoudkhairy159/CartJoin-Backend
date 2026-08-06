<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Adjustment;

use Modules\Wallet\App\Enums\WalletAdjustmentDirection;

/**
 * Adjustment request creation (T038). Requester identity is trusted context.
 */
final readonly class CreateWalletAdjustmentData
{
    public function __construct(
        public int $tenantId,
        public int $walletAccountId,
        public int $currencyId,
        public WalletAdjustmentDirection $direction,
        public string $amount,
        public string $reasonCode,
        public string $note,
        public string $idempotencyKey,
        public string $payloadHash,
        public ?string $evidencePath = null,
        public ?string $requestedByType = null,
        public ?int $requestedById = null,
        public ?\DateTimeInterface $expiresAt = null,
    ) {}
}
