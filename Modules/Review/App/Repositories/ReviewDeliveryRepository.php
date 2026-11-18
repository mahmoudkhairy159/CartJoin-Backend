<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

final class ReviewDeliveryRepository extends CustomBaseRepository implements ReviewDeliveryRepositoryInterface
{
    public function model(): string
    {
        return ReviewDeliveryRequest::class;
    }

    public function createPending(array $data): ReviewDeliveryRequest
    {
        return ReviewDeliveryRequest::create($data);
    }

    public function tenantForOrder(int $tenantId, int $orderId): Tenant
    {
        Order::where('tenant_id', $tenantId)->whereKey($orderId)->firstOrFail();

        return Tenant::withoutActiveScope()->whereKey($tenantId)->firstOrFail();
    }

    public function lockOrder(int $tenantId, int $orderId): Order
    {
        Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

        return Order::where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    public function request(int $tenantId, int $orderId): ?ReviewDeliveryRequest
    {
        return ReviewDeliveryRequest::where('tenant_id', $tenantId)->where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function deliveryReceipt(int $tenantId, int $orderId): ?OrderFulfillmentReceipt
    {
        return OrderFulfillmentReceipt::where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('target_status', OrderStatusCode::DELIVERED->value)->first();
    }

    public function buyer(Order $order): ?User
    {
        return $order->user_id === null ? null : User::whereKey($order->user_id)->where('blocked', 0)->first();
    }

    public function unreviewed(Order $order): Collection
    {
        return $order->items()->where('order_items.tenant_id', $order->tenant_id)->whereNotNull('product_id')
            ->whereNotIn('order_items.id', Review::where('tenant_id', $order->tenant_id)
                ->where('user_id', $order->user_id)->whereNotNull('order_item_id')->select('order_item_id'))
            ->get();
    }

    public function due(int $tenantId, int $after): Collection
    {
        return ReviewDeliveryRequest::where('tenant_id', $tenantId)->where('id', '>', $after)
            ->whereNull('sent_at')->whereNull('skipped_at')->where('attempts', '<', 5)
            ->where('due_at', '<=', now())->where('available_at', '<=', now())
            ->orderBy('id')->limit(200)->get();
    }
}
