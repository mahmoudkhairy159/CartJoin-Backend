<?php

declare(strict_types=1);

namespace Modules\Order\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\ShippingStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderFulfillmentReceipt;
use Prettus\Repository\Eloquent\BaseRepository;

final class OrderFulfillmentRepository extends BaseRepository implements OrderFulfillmentRepositoryInterface
{
    public function model(): string
    {
        return OrderFulfillmentReceipt::class;
    }

    public function lockOrder(int $tenantId, int $orderId): Order
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Fulfillment needs retained store/order locks.');
        }
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }

        return Order::query()->where('tenant_id', $tenantId)->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    public function items(Order $order): array
    {
        return $order->items()->where('tenant_id', $order->tenant_id)->orderBy('id')->lockForUpdate()->get()
            ->map(fn ($item) => ['id' => (int) $item->id, 'vendor_id' => $item->vendor_id === null ? null : (int) $item->vendor_id,
                'quantity' => (int) $item->quantity, 'refunded_quantity' => (int) $item->refunded_qty,
                'required_quantity' => (int) $item->quantity - (int) $item->refunded_qty])->all();
    }

    public function receipt(Order $order, OrderStatusCode $target): ?OrderFulfillmentReceipt
    {
        return OrderFulfillmentReceipt::query()->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)->where('target_status', $target->value)->first();
    }

    public function recordAndTransition(Order $order, PhysicalFulfillmentData $proof): OrderFulfillmentReceipt
    {
        $recordedAt = CarbonImmutable::now('UTC');
        $shipping = match ($proof->target) {
            OrderStatusCode::PROCESSING => ShippingStatus::PROCESSING,
            OrderStatusCode::SHIPPED => ShippingStatus::SHIPPED,
            default => ShippingStatus::DELIVERED,
        };
        $precise = Schema::hasColumn('order_fulfillment_receipts', 'precise_recorded_at')
            ? ['precise_occurred_at' => $proof->occurredAt, 'precise_recorded_at' => $recordedAt] : [];
        $receipt = OrderFulfillmentReceipt::create($precise + ['tenant_id' => $order->tenant_id, 'order_id' => $order->id,
            'target_status' => $proof->target, 'manifest_reference' => $proof->manifestReference, 'manifest_revision' => $proof->manifestRevision,
            'proof_hash' => $proof->proofHash, 'items_hash' => $proof->itemsHash, 'quantity_snapshot' => $proof->items,
            'is_test' => $proof->isTest, 'occurred_at' => $proof->occurredAt, 'recorded_at' => $recordedAt,
            'event_snapshot' => ['tenant_id' => (int) $order->tenant_id, 'order_id' => (int) $order->id,
                'order_number' => $order->order_number, 'user_id' => $order->user_id === null ? null : (int) $order->user_id,
                'status' => $proof->target->wireName(), 'payment_status' => $order->payment_status->value,
                'shipping_status' => $shipping->value, 'currency_id' => (int) $order->currency_id,
                'grand_total' => (string) $order->grand_total, 'placed_at' => $order->placed_at?->toIso8601String(),
                'recorded_at' => $recordedAt->toIso8601String()]]);
        if (! $receipt->exists) {
            throw new \RuntimeException('Fulfillment receipt was rejected.');
        }
        $from = $order->status;
        if (! $order->update(['status' => OrderStatus::from($proof->target->wireName()), 'shipping_status' => $shipping])) {
            throw new \RuntimeException('Fulfillment status update was rejected.');
        }
        $history = $order->statusHistory()->create(['tenant_id' => $order->tenant_id, 'from_status' => $from->value,
            'to_status' => $order->status->value, 'comment' => null, 'changed_by_type' => null, 'changed_by_id' => null,
            'fulfillment_receipt_id' => $receipt->id, 'occurred_at' => $proof->occurredAt,
            'is_test' => $proof->isTest, 'created_at' => now()]);
        if (! $history->exists) {
            throw new \RuntimeException('Fulfillment history was rejected.');
        }
        DB::table('order_fulfillment_publications')->insert(['tenant_id' => $order->tenant_id,
            'order_id' => $order->id, 'receipt_id' => $receipt->id, 'attempts' => 0,
            'available_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return $receipt;
    }
}
