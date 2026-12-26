<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Contracts\AdminOrderDropdownRepositoryInterface;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;

final class AdminOrderDropdownRepository extends CustomBaseRepository implements AdminOrderDropdownRepositoryInterface
{
    public function model(): string
    {
        return Order::class;
    }

    public function orders(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        // Search may match the buyer. Only load the fields needed by the picker label.
        return Order::query()
            ->select(['id', 'order_number', 'grand_total', 'currency_id'])
            ->with('currency:id,code')
            ->filter($filters)
            ->orderByDesc('id')
            ->paginate($perPage, page: $page);
    }

    public function items(int $orderId, ?string $search, int $perPage, int $page): LengthAwarePaginator
    {
        return OrderItem::query()
            ->select(['id', 'product_name', 'variant_name', 'sku', 'quantity', 'image_url'])
            ->where('order_id', $orderId)
            ->whereHas('order', fn ($order) => $order->whereColumn('orders.tenant_id', 'order_items.tenant_id'))
            ->filter(['search' => $search])
            ->orderBy('id')
            ->paginate($perPage, page: $page);
    }
}
