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
            'purchase_cycle' => $this->purchase_cycle,
            'basket_version' => $this->basket_version,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'currency_id' => (int) $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency?->code, null),
            'expires_at' => $this->expires_at,
            'items_count' => $this->whenCounted('items', fn () => (int) $this->items_count, 0),
            'subtotal' => (string) $this->subtotal,
            'discount_total' => (string) $this->discount_total,
            'tax_total' => (string) $this->tax_total,
            'shipping_total' => (string) $this->shipping_total,
            'grand_total' => (string) $this->grand_total,
            'coupon_code' => $this->coupon_code,
            'coupon_discount' => (string) $this->coupon_discount,
            'coupon_shipping_discount' => '0.00',
            'coupon_reason_code' => $this->coupon_reason_code,
            'coupon_message' => $this->coupon_message,
            'coupon_pending_shipping' => (bool) $this->coupon_pending_shipping,
            'items' => CartItemResource::collection($this->whenLoaded('items')),
            'wallet_applied' => '0.00',
            'wallet_hold_public_id' => null,
            'loyalty_redemption' => null,
            ...($this->tender_projection ?? []),
        ];
    }
}
