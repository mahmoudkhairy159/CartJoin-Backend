<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonImmutable;

interface OrderOperationsPhysicalReceiptReadInterface
{
    /** Frozen placement/lifecycle and known physical receipts, keyed by order ID; maximum 200 IDs. */
    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $knowledgeAsOf): array;
}
