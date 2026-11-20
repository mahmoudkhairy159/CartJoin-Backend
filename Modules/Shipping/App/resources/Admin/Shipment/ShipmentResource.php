<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Admin\Shipment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shipping\App\Http\Resources\Shared\ShipmentDeliveryExceptionResource;
use Modules\Order\App\Http\Resources\Admin\Order\OrderAddressResource;
use Modules\Order\App\Http\Resources\Admin\Order\OrderItemResource;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;

/**
 * Admin cross-tenant shipment view.
 *
 * The list endpoint eager-loads a thin set (tenant, shippingMethod, vendor,
 * events); the show endpoint loads the full context declared by
 * ShipmentController::showWith(). Every added key is guarded by whenLoaded()
 * so the same resource serves both without extra queries.
 *
 * Money (DECIMAL(10,2)) is passed through untouched — always a string, never
 * cast to a float.
 *
 * The shipments table has NO weight, dimension, package, cost, currency,
 * service-level or estimated-delivery columns. Nothing of that kind is
 * synthesised here.
 */
class ShipmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'vendor_id' => $this->vendor_id,
            'status' => $this->status?->value,
            'verified_status' => $this->verified_status?->value,
            'verified_status_at' => $this->verified_status_at,
            'delivery_exception' => $this->whenLoaded('deliveryException',
                fn () => ShipmentDeliveryExceptionResource::forRead($this->deliveryException, true)),
            'status_label' => $this->voided_at ? __('shipping::app.fulfillment.voided_label') : $this->status?->label(),
            'is_voided' => $this->voided_at ? 1 : 0,
            'voided_at' => $this->voided_at,
            'voided_reason' => $this->voided_reason,
            'carrier' => $this->carrier,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => $this->tracking_url,
            'shipping_method_id' => $this->shipping_method_id,
            'shipped_at' => $this->shipped_at,
            'delivered_at' => $this->delivered_at,
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name ?? $this->tenant->code,
                'code' => $this->tenant->code,
            ] : null),
            'shipping_method' => $this->whenLoaded('shippingMethod', fn () => $this->shippingMethod ? [
                'id' => $this->shippingMethod->id,
                'name' => $this->shippingMethod->name,
                'type' => $this->shippingMethod->type?->value,
                'type_label' => $this->shippingMethod->type?->label(),
                'carrier' => $this->shippingMethod->carrier,
                'estimated_days' => $this->shippingMethod->estimated_days,
                'zone' => $this->shippingMethod->relationLoaded('shippingZone') && $this->shippingMethod->shippingZone
                    ? [
                        'id' => $this->shippingMethod->shippingZone->id,
                        'name' => $this->shippingMethod->shippingZone->name,
                    ]
                    : null,
            ] : null),
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor ? [
                'id' => $this->vendor->id,
                'name' => $this->vendor->name ?? $this->vendor->slug,
                'slug' => $this->vendor->slug,
            ] : null),
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status?->value,
                'status_label' => $this->order->status?->label(),
                'payment_status' => $this->order->payment_status?->value,
                'payment_status_label' => $this->order->payment_status?->label(),
                'shipping_status' => $this->order->shipping_status?->value,
                'shipping_status_label' => $this->order->shipping_status?->label(),
                'subtotal' => $this->order->subtotal,
                'shipping_total' => $this->order->shipping_total,
                'grand_total' => $this->order->grand_total,
                'placed_at' => $this->order->placed_at,
                'currency' => $this->order->relationLoaded('currency') && $this->order->currency
                    ? [
                        'id' => $this->order->currency->id,
                        'code' => $this->order->currency->code,
                        'symbol' => $this->order->currency->symbol,
                        'name' => $this->order->currency->name,
                    ]
                    : null,
                'customer' => $this->order->relationLoaded('user') && $this->order->user
                    ? [
                        'id' => $this->order->user->id,
                        'name' => $this->order->user->name,
                        'email' => $this->order->user->email,
                        'phone' => $this->order->user->phone,
                    ]
                    : null,
                'invoice' => $this->order->relationLoaded('invoice') && $this->order->invoice
                    ? [
                        'id' => $this->order->invoice->id,
                        'invoice_number' => $this->order->invoice->invoice_number,
                    ]
                    : null,
            ] : null),
            // The platform records a shipment against the WHOLE order — there
            // is no per-shipment line split table. These are the order's lines.
            'destination_address' => $this->orderAddress('shipping'),
            'billing_address' => $this->orderAddress('billing'),
            'order_items' => $this->when(
                $this->relationLoaded('order') && $this->order?->relationLoaded('items'),
                fn () => OrderItemResource::collection($this->order->items),
            ),
            'labels' => $this->whenLoaded('labels', fn () => $this->labels->map(fn ($label) => [
                'id' => $label->id,
                'provider' => $label->relationLoaded('provider') && $label->provider ? [
                    'id' => $label->provider->id,
                    'code' => $label->provider->code,
                    'name' => $label->provider->name,
                ] : null,
                'tracking_number' => $label->tracking_number,
                'label_url' => $label->label_url,
                'created_at' => $label->created_at,
            ])->values()),
            // A quote is an indicative carrier price, NOT a charged cost.
            'rate_quotes' => $this->whenLoaded('rateQuotes', fn () => $this->rateQuotes->map(fn ($quote) => [
                'id' => $quote->id,
                'provider' => $quote->relationLoaded('provider') && $quote->provider ? [
                    'id' => $quote->provider->id,
                    'code' => $quote->provider->code,
                    'name' => $quote->provider->name,
                ] : null,
                'amount' => $quote->amount === null ? null : (string) $quote->amount,
                'currency' => $quote->relationLoaded('currency') && $quote->currency ? [
                    'id' => $quote->currency->id,
                    'code' => $quote->currency->code,
                    'symbol' => $quote->currency->symbol,
                ] : null,
                'expires_at' => $quote->expires_at,
                'is_expired' => (bool) $quote->is_expired,
            ])->values()),
            'events' => $this->whenLoaded('events', fn () => ShipmentEventResource::collection($this->events)),
            'events_count' => $this->when(
                $this->events_count !== null,
                fn () => (int) $this->events_count,
            ),
            // ShipmentService does not populate created_by_* yet, so this is
            // null on every existing row. Serialized for forward compatibility.
            'created_by' => $this->when(
                $this->created_by_type !== null || $this->created_by_id !== null,
                fn () => [
                    'type' => $this->created_by_type,
                    'id' => $this->created_by_id,
                ],
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Project one of the order's addresses by its `type` enum value
     * ('shipping' | 'billing'). Missing relation → the key is omitted.
     */
    protected function orderAddress(string $type): mixed
    {
        return $this->when(
            $this->relationLoaded('order') && $this->order?->relationLoaded('addresses'),
            function () use ($type) {
                $address = $this->order->addresses->firstWhere('type', $type);

                return $address ? new OrderAddressResource($address) : null;
            },
        );
    }
}
