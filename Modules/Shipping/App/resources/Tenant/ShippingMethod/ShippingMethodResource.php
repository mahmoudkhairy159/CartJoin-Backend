<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShippingMethod;

use Illuminate\Http\Resources\Json\JsonResource;

class ShippingMethodResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'shipping_zone_id' => $this->shipping_zone_id,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            'estimated_days' => $this->estimated_days,
            'carrier' => $this->carrier,
            'shipping_zone' => $this->whenLoaded('shippingZone', fn () => [
                'id' => $this->shippingZone->id,
                'name' => $this->shippingZone->name,
            ]),
            'rates' => $this->whenLoaded('rates', fn () => $this->rates->map(fn ($r) => [
                'id' => $r->id,
                'rate' => (string) $r->rate,
                'is_free' => (bool) $r->is_free,
                'min_order_amount' => $r->min_order_amount !== null ? (string) $r->min_order_amount : null,
                'max_order_amount' => $r->max_order_amount !== null ? (string) $r->max_order_amount : null,
                'min_weight' => $r->min_weight !== null ? (string) $r->min_weight : null,
                'max_weight' => $r->max_weight !== null ? (string) $r->max_weight : null,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
