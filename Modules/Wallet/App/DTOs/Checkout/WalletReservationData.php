<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Reserve/replace one active hold for a checkout attempt (T037).
 */
final readonly class WalletReservationData
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $currencyId,
        public string $eligibleRemainder,
        public ?string $requestedAmount,
        public bool $useMaximum,
        public string $idempotencyKey,
        public string $policyChecksum,
        public string $payloadHash,
        public ?int $cartId = null,
        public ?string $paymentAttemptKey = null,
        public ?string $correlationId = null,
        public bool $shippingSelected = false,
        public ?string $quoteRevision = null,
    ) {}
}
