<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\OrderQuantityReduction;

final class OrderQuantityReductionRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return OrderQuantityReduction::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function forOrder(int $tenantId, int $orderId): Builder
    {
        return OrderQuantityReduction::query()->where('tenant_id', $tenantId)->where('order_id', $orderId);
    }

    public function forOrders(int $tenantId, array $orderIds): Builder
    {
        return OrderQuantityReduction::query()->where('tenant_id', $tenantId)->whereIn('order_id', $orderIds);
    }

    public function currentRevision(Builder $history): int
    {
        return max((int) (clone $history)->max('revision'), (int) (clone $history)->max('abandoned_revision'));
    }
}
