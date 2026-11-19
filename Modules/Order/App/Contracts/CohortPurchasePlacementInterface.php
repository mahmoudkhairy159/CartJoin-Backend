<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface CohortPurchasePlacementInterface
{
    /** Called transactionally by the Invoice producer when linking a newly placed order. */
    public function attachInvoice(int $tenantId, int $orderId, int $invoiceId): void;
}
