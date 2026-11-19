<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

interface RefundCommissionClawbackReplayInterface
{
    /** Replay successful original-item refunds; no provider or refund-state changes. */
    public function replayForOrderItems(int $tenantId, array $originalItemIds): void;
}
