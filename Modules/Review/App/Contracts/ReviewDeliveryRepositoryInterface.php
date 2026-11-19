<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

interface ReviewDeliveryRepositoryInterface
{
    public function tenantForOrder(int $tenantId, int $orderId): Tenant;

    public function lockOrder(int $tenantId, int $orderId): Order;

    public function request(int $tenantId, int $orderId): ?ReviewDeliveryRequest;

    public function deliveryReceipt(int $tenantId, int $orderId): ?OrderFulfillmentReceipt;

    public function buyer(Order $order): ?User;

    public function unreviewed(Order $order): Collection;

    public function due(int $tenantId, int $after): Collection;

    public function createPending(array $data): ReviewDeliveryRequest;

    public function hasTestDelivery(int $tenantId, int $orderId): bool;

    public function owner(int $userId): ?User;

    public function related(int $tenantId, int $userId): bool;

    public function tenantActive(int $tenantId): bool;
}
