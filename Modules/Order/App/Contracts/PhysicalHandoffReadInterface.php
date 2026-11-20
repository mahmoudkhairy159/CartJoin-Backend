<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

/** Retained partial obligations, independent of whole-order status and payment collection. */
interface PhysicalHandoffReadInterface
{
    /** Test observations protect existing reservations but cannot qualify live fulfillment. */
    public function hasForOrder(int $tenantId, int $orderId, bool $includeTest = true): bool;

    public function hasForInvoice(int $tenantId, int $invoiceId): bool;

    /** @return list<int> */
    public function ordersWithHandoff(int $tenantId, array $orderIds): array;

    /** @return list<int> */
    public function invoicesWithHandoff(int $tenantId, array $invoiceIds): array;
}
