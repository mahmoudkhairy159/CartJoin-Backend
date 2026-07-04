<?php

declare(strict_types=1);

namespace Modules\Cart\App\resources\User\Cart;

use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency?->code, null),
            'expires_at' => $this->expires_at,
            'items_count' => $this->whenCounted('items', fn () => (int) $this->items_count, 0),
            'subtotal' => (string) $this->subtotal,
            'discount_total' => (string) $this->discount_total,
            'tax_total' => (string) $this->tax_total,
            'shipping_total' => (string) $this->shipping_total,
            'grand_total' => (string) $this->grand_total,
            'coupon_code' => $this->coupon_code,
            'items' => [
                'data' => CartItemResource::collection($this->whenLoaded('items')),
            ],
        ];
    }
}
