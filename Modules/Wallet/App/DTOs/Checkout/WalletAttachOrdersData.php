<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Attach the customer's active cart hold to N immutable order snapshots at
 * once — the multi-vendor form of {@see WalletAttachOrderData}.
 *
 * The producer splits the single cart hold into one child hold per leg with
 * a positive `walletAmount`; the legs' wallet amounts MUST sum exactly to the
 * hold's amount (the same tender-mismatch invariant `attachOrder` enforces
 * for one order). `idempotencyKey` identifies this split command; each child
 * derives its own deterministic key from the parent hold and the order id.
 *
 * @property list<WalletOrderTenderLeg> $legs
 */
final readonly class WalletAttachOrdersData
{
    /**
     * @param  list<WalletOrderTenderLeg>  $legs
     */
    public function __construct(
        public int $tenantId,
        public int $userId,
        public int $cartId,
        public int $currencyId,
        public array $legs,
        public string $idempotencyKey,
        public string $payloadHash,
        public ?string $paymentAttemptKey = null,
        public ?string $correlationId = null,
        public ?string $quoteRevision = null,
        public ?string $baseQuoteRevision = null,
        public ?int $shippingMethodId = null,
    ) {}
}
