<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Checkout;

/**
 * Release an order's attached hold on pre-confirmation failure/cancellation (T037).
 */
final readonly class WalletOrderReleaseData
{
    public function __construct(
        public int $tenantId,
        public int $orderId,
        public string $idempotencyKey,
        public string $reason = 'order-failed',
        public ?string $correlationId = null,
    ) {}
}
