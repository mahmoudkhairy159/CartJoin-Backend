<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Attach the active cart hold to the immutable order snapshot (T037).
 */
final readonly class WalletAttachOrderData
{
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $orderId,
        public int $currencyId,
        public string $eligibleRemainder,
        public string $walletAmount,
        public string $externalAmount,
        public string $idempotencyKey,
        public string $sourceEventKey,
        public string $payloadHash,
        public ?int $cartId = null,
        public ?string $paymentAttemptKey = null,
        public ?string $correlationId = null,
        public ?string $quoteRevision = null,
        public ?string $baseQuoteRevision = null,
        public ?int $shippingMethodId = null,
    ) {}
}
