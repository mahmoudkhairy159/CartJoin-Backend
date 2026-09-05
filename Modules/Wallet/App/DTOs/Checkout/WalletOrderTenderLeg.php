<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * One order's share of a cart-level Wallet authorisation.
 *
 * Carries the same tender equation as {@see WalletAttachOrderData}, but for
 * a single child order of a multi-vendor checkout:
 * `walletAmount + externalAmount === eligibleRemainder`, all non-negative.
 * A leg whose `walletAmount` is zero attaches nothing — that order simply
 * carries no Wallet tender.
 */
final readonly class WalletOrderTenderLeg
{
    public function __construct(
        public int $orderId,
        public string $eligibleRemainder,
        public string $walletAmount,
        public string $externalAmount,
    ) {}
}
