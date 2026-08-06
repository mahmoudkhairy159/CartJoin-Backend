<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Release the customer's active cart hold (T037).
 */
final readonly class WalletReleaseData
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public string $idempotencyKey,
        public ?int $cartId = null,
        public ?string $correlationId = null,
    ) {}
}
