<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Carbon\CarbonInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;

interface CohortPurchaseIdentityRepositoryInterface
{
    public function retainOrder(Order $order): void;

    public function retainItem(OrderItem $item): void;

    public function chunk(?int $tenantId, ?int $vendorId, int $afterId, int $limit): array;

    public function physicalTestOrders(int $tenantId, array $ids, CarbonInterface $exclusiveAsOf): array;

    public function attachInvoice(int $tenantId, int $orderId, int $invoiceId): void;
}
