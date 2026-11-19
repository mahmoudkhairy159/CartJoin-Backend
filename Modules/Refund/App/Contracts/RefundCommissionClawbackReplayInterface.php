<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

interface RefundCommissionClawbackReplayInterface
{
    /** Replay successful original-item refunds, optionally restricted to a finite list of refund IDs. */
    public function replayForOrderItems(int $tenantId, array $originalItemIds, ?array $refundIds = null): void;
}
