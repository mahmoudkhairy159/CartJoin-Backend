<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Published when an order redemption's item/vendor allocation is recorded.
 * SettlementPayout consumes this (tenant-funded discount attribution).
 */
final class LoyaltyAllocationRecorded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $orderId,
        public readonly string $orderRedemptionPublicId,
        public readonly array $allocations,
    ) {}
}
