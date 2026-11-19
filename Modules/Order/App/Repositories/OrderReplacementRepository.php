<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;

final class OrderReplacementRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Order::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function create(array $attributes): Order
    {
        $order = new Order;
        $order->forceFill($attributes)->save();

        return $order;
    }
}
