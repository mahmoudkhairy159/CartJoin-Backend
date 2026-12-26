<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderReplacementRepositoryInterface;
use Modules\Order\App\Models\Order;

final class OrderReplacementRepository extends CustomBaseRepository implements OrderReplacementRepositoryInterface
{
    public function model(): string
    {
        return Order::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function copyAddresses(Order $original, Order $replacement, array $shipping): void
    {
        $replacement->addresses()->create([...$shipping, 'tenant_id' => $replacement->tenant_id, 'type' => 'shipping']);
        $addresses = $original->addresses()->where('tenant_id', $replacement->tenant_id)->get();
        foreach ($addresses->where('type', 'billing') as $address) {
            $replacement->addresses()->save($address->replicate(['order_id']));
        }
    }

    public function recordLine(Order $replacement, array $attributes): void
    {
        $replacement->items()->create(['tenant_id' => $replacement->tenant_id] + $attributes);
    }

    public function createReplacement(array $attributes): Order
    {
        $order = new Order;
        $order->forceFill($attributes)->save();

        return $order;
    }
}
