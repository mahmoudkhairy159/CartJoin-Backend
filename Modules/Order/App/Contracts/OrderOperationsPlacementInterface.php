<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface OrderOperationsPlacementInterface
{
    /** Retain forward placement in the producer's transaction; never backfill legacy history. */
    public function retain(int $tenantId, int $orderId): void;

    public function bindInvoice(int $tenantId, array $orderIds, int $invoiceId): void;
}
