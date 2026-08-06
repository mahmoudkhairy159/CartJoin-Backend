<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Order Wallet allocation recorded (publishes allocation facts for
 * SettlementPayout without exposing wallet account data).
 */
final class OrderWalletAllocationRecorded
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $orderId,
        public readonly string $paymentPublicId,
        public readonly string $capturedAmount,
        public readonly array $allocations,
    ) {}
}
