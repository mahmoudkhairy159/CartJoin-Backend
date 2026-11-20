<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;

interface OrderAmendmentGuardInterface
{
    /** Caller holds the tenant and order mutation locks. */
    public function assertEditable(Order $order): void;

    public function hasPendingQuantityReduction(int $tenantId, int $orderId): bool;

    /** @return list<int> */
    public function ordersWithPendingQuantityReduction(int $tenantId, array $orderIds): array;

    public function matchesPendingQuantityReduction(int $tenantId, int $orderId, int $receiptId): bool;
}
