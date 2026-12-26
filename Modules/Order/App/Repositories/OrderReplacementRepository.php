<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\OrderReplacementRepositoryInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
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
        $this->requireStored($replacement->addresses()->create([
            ...$shipping, 'tenant_id' => $replacement->tenant_id, 'type' => 'shipping',
        ]));
        $billing = $original->addresses()->where('tenant_id', $replacement->tenant_id)
            ->where('type', OrderAddressTypeCode::BILLING->value)->get();
        foreach ($billing as $address) {
            $copy = $address->replicate(['order_id']);
            $replacement->addresses()->save($copy);
            $this->requireStored($copy);
        }
    }

    public function recordLine(Order $replacement, array $attributes): void
    {
        $this->requireStored($replacement->items()->create(['tenant_id' => $replacement->tenant_id] + $attributes));
    }

    public function createReplacement(array $attributes): Order
    {
        $order = new Order;
        $order->forceFill($attributes)->save();

        return $this->requireStored($order);
    }
}
