<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\Shipment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shipping\App\Http\Resources\Shared\ShipmentDeliveryExceptionResource;
use Modules\Shipping\App\Services\ShipmentDeliveryExceptionService;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;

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
            'manual_status_options' => $this->voided_at === null ? array_column(($this->verified_status ?? $this->status)->manualNext(), 'value') : [],
            'delivery_exception' => $this->whenLoaded('deliveryException',
                fn () => ShipmentDeliveryExceptionResource::forRead($this->deliveryException, true)),
            'delivery_exception_actions' => $this->when($this->relationLoaded('deliveryException'),
                fn () => ShipmentDeliveryExceptionService::actions($this->resource, $this->deliveryException)),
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
            'order' => $this->whenLoaded('order', fn () => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status,
            ]),
            'shipping_method' => $this->whenLoaded('shippingMethod', fn () => [
                'id' => $this->shippingMethod->id,
                'name' => $this->shippingMethod->name,
                'type' => $this->shippingMethod->type?->value,
                'type_label' => $this->shippingMethod->type?->label(),
            ]),
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor ? [
                'id' => $this->vendor->id,
                'name' => $this->vendor->name ?? $this->vendor->slug,
            ] : null),
            'events' => $this->whenLoaded('events', fn () => ShipmentEventResource::collection($this->events)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
