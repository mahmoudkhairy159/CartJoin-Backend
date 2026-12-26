<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;

interface PaidOrderItemBasisRepositoryInterface
{
    public function purchase(int $tenantId, int $orderId): Order;
}
