<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Support;

use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Events\ReturnStatusChanged;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewPublished;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Events\ShipmentMilestoneRecorded;
use Modules\Shipping\App\Events\ShipmentStatusChanged;
use Modules\User\App\Events\UserRegistered;

final class WebhookEventSerializer
{
    /** @return list<array{event_type:string,tenant_id:int,event_key:string,occurred_at:DateTimeInterface,data:array}> */
    public function serialize(object $event): array
    {
        return match (true) {
            $event instanceof OrderPlaced => [$this->order('order.placed', $event->order)],
            $event instanceof OrderConfirmed => [$this->order('order.confirmed', $event->order)],
            $event instanceof OrderCancelled => [$this->order('order.cancelled', $event->order)],
            $event instanceof OrderDelivered => [$this->order('order.delivered', $event->order, ['is_test' => $event->isTest ?? false,
                'fulfillment_occurred_at' => ($event->occurredAt ?? null)?->toIso8601String()], null, $event->snapshot ?? null)],
            $event instanceof OrderStatusChanged => [$this->order('order.status_changed', $event->order, [
                'from_status' => $this->value($event->from), 'to_status' => $this->value($event->to),
                'is_test' => $event->isTest ?? false, 'fulfillment_occurred_at' => ($event->occurredAt ?? null)?->toIso8601String(),
            ], sprintf('%s:%s', $this->value($event->from), $this->value($event->to)), $event->snapshot ?? null)],
            $event instanceof PaymentSucceeded => [$this->payment('payment.succeeded', $event->payment)],
            $event instanceof PaymentFailed => [$this->payment('payment.failed', $event->payment)],
            $event instanceof RefundSucceeded => [$this->refund($event->refund)],
            $event instanceof ShipmentStatusChanged, $event instanceof ShipmentMilestoneRecorded => $this->shipment($event),
            $event instanceof LowStockThresholdReached => [$this->lowStock($event)],
            $event instanceof ReviewPublished => $this->review($event),
            $event instanceof ReturnStatusChanged => $this->returnEvents($event),
            $event instanceof UserRegistered => [$this->user($event)],
            default => [],
        };
    }

    private function order(string $type, object $order, array $extra = [], ?string $transition = null, ?array $snapshot = null): array
    {
        $data = [
            'order_id' => (int) $order->id,
            'order_number' => (string) $order->order_number,
            'user_id' => (int) $order->user_id,
            'status' => $this->value($order->status),
            'payment_status' => $this->value($order->payment_status),
            'shipping_status' => $this->value($order->shipping_status),
            'currency_id' => (int) $order->currency_id,
            'grand_total' => (string) $order->grand_total,
            'placed_at' => $order->placed_at?->toIso8601String(),
        ] + $extra;
        $recordedAt = null;
        if ($snapshot !== null) {
            if (($snapshot['tenant_id'] ?? null) !== (int) $order->tenant_id || ($snapshot['order_id'] ?? null) !== (int) $order->id) {
                throw new \InvalidArgumentException('Fulfillment event snapshot ownership mismatch.');
            }
            $data = array_replace($data, array_intersect_key($snapshot, array_flip(['order_id', 'order_number', 'user_id',
                'status', 'payment_status', 'shipping_status', 'currency_id', 'grand_total', 'placed_at'])));
            $recordedAt = isset($snapshot['recorded_at']) ? CarbonImmutable::parse($snapshot['recorded_at'], 'UTC') : null;
        }

        return $this->result($type, $order, 'order:'.$order->id.':'.($transition ?? $type), $data, $recordedAt);
    }

    /**
     * 079-multi-vendor-checkout: a checkout-originated payment charges an
     * umbrella invoice and has no single `order_id` — it is emitted as
     * null (never coerced to 0), alongside `invoice_id` and the full list of
     * `order_ids` the payment settles (`[order_id]` for a legacy payment).
     */
    private function payment(string $type, object $payment, array $extra = []): array
    {
        $orderIds = method_exists($payment, 'affectedOrderIds')
            ? $payment->affectedOrderIds()
            : ($payment->order_id !== null ? [(int) $payment->order_id] : []);

        return $this->result($type, $payment, 'payment:'.$payment->id.':'.$type, [
            'payment_id' => (int) $payment->id,
            'order_id' => $payment->order_id !== null ? (int) $payment->order_id : null,
            'invoice_id' => $payment->invoice_id !== null ? (int) $payment->invoice_id : null,
            'order_ids' => $orderIds,
            'provider' => $this->value($payment->provider),
            'amount' => (string) $payment->amount,
            'currency_id' => (int) $payment->currency_id,
            'status' => $this->value($payment->status),
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ] + $extra);
    }

    private function refund(object $refund): array
    {
        return $this->result('payment.refunded', $refund, 'refund:'.$refund->id.':succeeded', [
            'refund_id' => (int) $refund->id,
            'payment_id' => (int) $refund->payment_id,
            'order_id' => (int) $refund->order_id,
            'amount' => (string) $refund->amount,
            'currency_id' => (int) $refund->currency_id,
            'status' => $this->value($refund->status),
            'destination' => $this->value($refund->destination),
            'settled_at' => $refund->settled_at?->toIso8601String(),
        ]);
    }

    private function shipment(ShipmentStatusChanged|ShipmentMilestoneRecorded $event): array
    {
        $shipment = $event->shipment;
        $base = [
            'shipment_id' => (int) $shipment->id,
            'order_id' => (int) $shipment->order_id,
            'vendor_id' => $shipment->vendor_id ? (int) $shipment->vendor_id : null,
            'status' => $this->value($shipment->status),
            'carrier' => $shipment->carrier,
            'tracking_number' => $shipment->tracking_number,
            'shipped_at' => $shipment->shipped_at?->toIso8601String(),
            'delivered_at' => $shipment->delivered_at?->toIso8601String(),
        ];
        if ($event instanceof ShipmentMilestoneRecorded) {
            $base['status'] = $event->milestone->value;
            return [$this->result('shipment.dispatched', $shipment, 'shipment:'.$shipment->id.':dispatched', $base, $event->occurredAt)];
        }

        $events = [$this->result('shipment.status_changed', $shipment, sprintf('shipment:%s:%s:%s', $shipment->id, $event->from->value, $event->to->value), $base + [
            'from_status' => $event->from->value, 'to_status' => $event->to->value,
        ])];
        if ($event->to === ShipmentStatus::DISPATCHED) {
            $events[] = $this->result('shipment.dispatched', $shipment, 'shipment:'.$shipment->id.':dispatched', $base);
        }
        if ($event->to === ShipmentStatus::DELIVERED) {
            $events[] = $this->result('shipment.delivered', $shipment, 'shipment:'.$shipment->id.':delivered', $base);
        }

        return $events;
    }

    private function lowStock(LowStockThresholdReached $event): array
    {
        $balance = $event->balance;

        return $this->result('inventory.low_stock', $balance, sprintf('inventory:%s:%s', $balance->id, $event->operation ?? $balance->updated_at?->getTimestamp() ?? time()), [
            'inventory_balance_id' => (int) $balance->id,
            'variant_id' => (int) $balance->variant_id,
            'location_id' => (int) $balance->location_id,
            'on_hand' => (int) $balance->on_hand,
            'reserved' => (int) $balance->reserved,
            'available' => (int) $balance->available,
            'low_stock_threshold' => (int) $balance->low_stock_threshold,
        ], $event->occurredAt ?? null);
    }

    private function review(ReviewPublished $event): array
    {
        $review = $event->review;
        $revision = $event->revision ?? null;
        if ($revision === null || $review->status !== ReviewStatus::APPROVED || $revision !== (int) ($review->revision ?? 1)) {
            return [];
        }

        return [$this->result(WebhookEventCatalog::REVIEW_PUBLISHED, $review, 'review:'.$review->id.':published:v2:'.$revision, [
            'review_id' => (int) $review->id,
            'product_id' => (int) $review->product_id,
            'revision' => $revision,
            'rating' => (int) $review->rating,
            'is_verified_purchase' => (int) $review->is_verified_purchase,
        ])];
    }

    private function returnEvents(ReturnStatusChanged $event): array
    {
        $type = match ($event->to) {
            ReturnStatus::APPROVED => 'return.approved',
            ReturnStatus::REFUNDED => 'return.refunded',
            default => null,
        };
        if ($type === null) {
            return [];
        }
        $return = $event->return;

        return [$this->result($type, $return, 'return:'.$return->id.':'.$event->to->value, [
            'return_id' => (int) $return->id,
            'return_number' => (string) $return->return_number,
            'order_id' => (int) $return->order_id,
            'user_id' => (int) $return->user_id,
            'status' => $event->to->value,
            'refund_method' => $this->value($return->refund_method),
        ])];
    }

    private function user(UserRegistered $event): array
    {
        $user = $event->user;

        return $this->result('user.registered', $user, 'user:'.$user->id.':registered', [
            'user_id' => (int) $user->id,
            'name' => filter_var($user->name, FILTER_VALIDATE_EMAIL) ? '' : (string) $user->name,
            'registered_from' => $user->registered_from,
            'verified_at' => $user->verified_at?->toIso8601String(),
        ]);
    }

    private function result(string $type, object $model, string $key, array $data, ?DateTimeInterface $recordedAt = null): array
    {
        return [
            'event_type' => $type,
            'tenant_id' => (int) $model->tenant_id,
            'event_key' => $key,
            'occurred_at' => $recordedAt ?? $model->updated_at ?? $model->created_at ?? now(),
            'data' => $data,
        ];
    }

    private function value(mixed $value): int|string|null
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
