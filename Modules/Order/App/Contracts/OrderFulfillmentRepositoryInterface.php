<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;

interface OrderFulfillmentRepositoryInterface
{
    public function lockOrder(int $tenantId, int $orderId): Order;

    public function items(Order $order): array;

    public function receipt(Order $order, OrderStatusCode $target): ?OrderFulfillmentReceipt;

    public function recordAndTransition(Order $order, PhysicalFulfillmentData $proof): OrderFulfillmentReceipt;
}
