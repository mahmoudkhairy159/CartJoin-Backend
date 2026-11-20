<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Side-effect-free preview input (T037).
 */
final readonly class WalletPreviewData
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $currencyId,
        public string $eligibleRemainder,
        public ?string $requestedAmount = null,
        public bool $useMaximum = false,
        public ?int $cartId = null,
        public ?string $quoteRevision = null,
    ) {}
}
