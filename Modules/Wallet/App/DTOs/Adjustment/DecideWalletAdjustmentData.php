<?php

declare(strict_types=1);

namespace Modules\Wallet\App\DTOs\Adjustment;

/**
 * Adjustment decision (approve/reject). Decider identity is trusted context
 * and cannot equal the requester (T038).
 */
final readonly class DecideWalletAdjustmentData
{
    public function __construct(
        public int $tenantId,
        public string $adjustmentPublicId,
        public string $decisionNote,
        public ?string $decidedByType = null,
        public ?int $decidedById = null,
    ) {}
}
