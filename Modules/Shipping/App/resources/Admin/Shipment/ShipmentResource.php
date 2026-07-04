<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Admin\Shipment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shipping\App\resources\Tenant\ShipmentEvent\ShipmentEventResource;

/**
 * Admin cross-tenant shipment view. Adds tenant eager-loaded.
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
            'status_label' => $this->status?->label(),
            'carrier' => $this->carrier,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => $this->tracking_url,
            'shipping_method_id' => $this->shipping_method_id,
            'shipped_at' => $this->shipped_at,
            'delivered_at' => $this->delivered_at,
            'tenant' => $this->whenLoaded('tenant', fn () => [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name ?? $this->tenant->code,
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
