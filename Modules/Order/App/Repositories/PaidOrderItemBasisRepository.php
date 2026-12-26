<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\PaidOrderItemBasisRepositoryInterface;
use Modules\Order\App\Models\Order;

final class PaidOrderItemBasisRepository extends CustomBaseRepository implements PaidOrderItemBasisRepositoryInterface
{
    public function model(): string
    {
        return Order::class;
    }

    public function purchase(int $tenantId, int $orderId): Order
    {
        return Order::query()->where('tenant_id', $tenantId)->whereKey($orderId)->firstOrFail()
            ->load(['items' => fn ($q) => $q->where('tenant_id', $tenantId)->orderBy('id')]);
    }
}
