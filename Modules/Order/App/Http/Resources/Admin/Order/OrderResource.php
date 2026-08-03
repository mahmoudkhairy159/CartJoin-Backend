<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Admin\Order;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Order\App\Http\Resources\Admin\Order\OrderItemResource;
use Modules\Order\App\Http\Resources\Admin\Order\OrderAddressResource;

class OrderResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'order_number' => $this->order_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'payment_status' => $this->payment_status?->value,
            'payment_status_label' => $this->payment_status?->label(),
            'shipping_status' => $this->shipping_status?->value,
            'shipping_status_label' => $this->shipping_status?->label(),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_discount' => $this->coupon_discount,
            'coupon_code' => $this->coupon_code,
            'tax_total' => $this->tax_total,
            'shipping_total' => $this->shipping_total,
            'grand_total' => $this->grand_total,
            'currency_id' => $this->currency_id,
            'notes' => $this->notes,
            'placed_at' => $this->placed_at,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'email' => $this->user?->email,
                'phone' => $this->user?->phone,
            ]),
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection($this->items)),
            'addresses' => $this->whenLoaded('addresses', fn () => OrderAddressResource::collection($this->addresses)),
            'status_history' => $this->whenLoaded('statusHistory'),
            'notes_relation' => $this->whenLoaded('notes'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
