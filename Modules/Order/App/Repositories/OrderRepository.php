<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;
use Modules\Tenant\App\Models\Tenant;

class OrderRepository extends CustomBaseRepository
{
    public function findForConfirmation(int $id, ?int $tenantId): Order
    {
        return DB::transaction(function () use ($id, $tenantId): Order {
            $order = Order::query()->whereKey($id)
                ->when($tenantId !== null, fn ($orders) => $orders->where('tenant_id', $tenantId))
                ->firstOrFail(['id', 'tenant_id', 'order_number', 'status', 'payment_status', 'currency_id',
                    'placed_at', 'payable_total', 'refunded_total']);

            return $order->load([
                'currency:id,code',
                'items' => fn ($items) => $items->where('tenant_id', $order->tenant_id)->orderBy('id')
                    ->select('id', 'order_id', 'product_name', 'variant_name', 'sku', 'quantity', 'refunded_qty'),
            ]);
        });
    }

    public function lockedForMutation(int $tenantId, int $orderId): Order
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    public function findScoped(int $tenantId, int $orderId): Order
    {
        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->firstOrFail();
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
