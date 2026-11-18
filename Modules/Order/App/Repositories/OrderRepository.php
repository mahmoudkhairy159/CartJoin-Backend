<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

class OrderRepository extends CustomBaseRepository
{
    public function lockedForMutation(int $tenantId, int $orderId): Order
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    public function model(): string
    {
        return Order::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
