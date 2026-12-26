<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Modules\Review\App\Contracts\ReviewDeliveryRepositoryInterface;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewDeliveryRequest;
use Modules\Review\App\Support\ReviewReminderMode;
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
        $request = ReviewDeliveryRequest::create($data);
        if (! $request->exists) {
            throw new \RuntimeException('ReviewDeliveryRequest creation was rejected.');
        }

        return $request;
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
        return $order->user_id === null ? null : User::whereKey($order->user_id)->where('blocked', 0)->where('is_active', 1)->where('is_guest', 0)->whereNull('deleted_by_user_at')->first();
    }

    public function unreviewed(Order $order): Collection
    {
        return $order->items()->where('order_items.tenant_id', $order->tenant_id)->whereNotNull('product_id')
            ->whereExists(fn ($query) => \Modules\Review\App\Support\ReviewPurchaseEligibility::apply(
                $query->selectRaw('1')->from('orders')->whereColumn('orders.id', 'order_items.order_id')
                    ->whereColumn('orders.tenant_id', 'order_items.tenant_id'),
            ))
            ->whereNotIn('order_items.product_id', Review::where('tenant_id', $order->tenant_id)
                ->where('user_id', $order->user_id)->select('product_id'))
            ->get()->unique('product_id')->values();
    }

    public function due(int $tenantId, int $after): Collection
    {
        return ReviewDeliveryRequest::where('tenant_id', $tenantId)->where('id', '>', $after)
            ->where('source_version', ReviewReminderMode::active() ?? 0)->whereNull('sent_at')->whereNull('skipped_at')
            ->where('due_at', '<=', now())->whereHas('channels', fn ($query) => $query->where('tenant_id', $tenantId)
            ->whereIn('status', [1, 5])->where(fn ($due) => $due->where('available_at', '<=', now())
            ->orWhere('review_delivery_requests.deadline_at', '<=', now())))
            ->orderBy('id')->limit(200)->get();
    }

    public function hasTestDelivery(int $tenantId, int $orderId): bool
    {
        return OrderFulfillmentReceipt::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('target_status', OrderStatusCode::DELIVERED->value)->where('is_test', 1)->exists()
            || DB::table('order_status_history')->where('tenant_id', $tenantId)->where('order_id', $orderId)
                ->where('to_status', 'delivered')->where('is_test', 1)->exists();
    }

    public function owner(int $userId): ?User
    {
        return User::query()->whereKey($userId)->lockForUpdate()->first();
    }

    public function related(int $tenantId, int $userId): bool
    {
        return DB::table('tenant_customers')->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('is_active', 1)->where('blocked', 0)->lockForUpdate()->first() !== null;
    }

    public function tenantActive(int $tenantId): bool
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->where('is_active', 1)->exists();
    }
}
