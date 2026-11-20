<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShippingRate;

use Illuminate\Http\Resources\Json\JsonResource;

class ShippingRateResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'shipping_method_id' => $this->shipping_method_id,
            'tenant_id' => $this->tenant_id,
            'min_order_amount' => $this->min_order_amount !== null ? (string) $this->min_order_amount : null,
            'max_order_amount' => $this->max_order_amount !== null ? (string) $this->max_order_amount : null,
            'min_weight' => $this->min_weight !== null ? (string) $this->min_weight : null,
            'max_weight' => $this->max_weight !== null ? (string) $this->max_weight : null,
            'rate' => (string) $this->rate,
            'is_free' => (bool) $this->is_free,
            'priority' => $this->priority,
            'shipping_method' => $this->whenLoaded('shippingMethod', fn () => [
                'id' => $this->shippingMethod->id,
                'name' => $this->shippingMethod->name,
                'type' => $this->shippingMethod->type,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
