<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Vendor\Order;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderItemResource;
use Modules\Order\App\Http\Resources\Vendor\Order\OrderAddressResource;

class OrderResource extends JsonResource
{
    /**
     * Vendor PII-redacted resource.
     * Exposes only buyer name + shipping address — NEVER email or phone.
     * This is a structural omission, not a conditional redaction.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_number' => $this->order_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'payment_status' => $this->payment_status?->value,
            'shipping_status' => $this->shipping_status?->value,
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_discount' => $this->coupon_discount,
            'tax_total' => $this->tax_total,
            'shipping_total' => $this->shipping_total,
            'grand_total' => $this->grand_total,
            'currency_id' => $this->currency_id,
            'coupon_code' => $this->coupon_code,
            'placed_at' => $this->placed_at,
            // PII-redacted buyer info: only name + shipping address
            'buyer_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'shipping_address' => $this->whenLoaded('addresses', fn () => $this->addresses
                ->where('type', 'shipping')
                ->first()
                ? new OrderAddressResource($this->addresses->where('type', 'shipping')->first())
                : null),
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection(
                // Filter to only vendor's own items via the vendor-scoped collection
                $this->items,
            )),
            'status_history' => $this->whenLoaded('statusHistory'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
