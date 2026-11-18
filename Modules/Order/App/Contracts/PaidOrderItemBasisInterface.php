<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\DTOs\PaidOrderBasisData;

interface PaidOrderItemBasisInterface
{
    public function forOrder(int $tenantId, int $orderId): PaidOrderBasisData;
}
