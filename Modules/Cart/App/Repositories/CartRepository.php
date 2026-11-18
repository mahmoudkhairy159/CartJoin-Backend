<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\Cart;

class CartRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Cart::class;
    }

    public function orderItemsForBuyer(int $tenantId, int $userId, int $orderId): \Illuminate\Support\Collection
    {
        $order = \Modules\Order\App\Models\Order::query()->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->whereKey($orderId)->firstOrFail();

        return $order->items()->where('tenant_id', $tenantId)->orderBy('variant_id')->get(['variant_id', 'quantity']);
    }

    protected function fileFields(): array
    {
        return [];
    }
}
