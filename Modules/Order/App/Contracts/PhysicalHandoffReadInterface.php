<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

/** Retained partial obligations, independent of whole-order status and payment collection. */
interface PhysicalHandoffReadInterface
{
    public function hasForOrder(int $tenantId, int $orderId): bool;

    public function hasForInvoice(int $tenantId, int $invoiceId): bool;
}
