<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

interface CommissionAdjustmentReferenceRepositoryInterface
{
    public function matches(int $tenantId, int $vendorId, int $currencyId, ?int $orderId, ?int $orderItemId): bool;
}
