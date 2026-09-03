<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Tenant\Order;

use Illuminate\Http\Resources\Json\JsonResource;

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
            'shipping_status' => $this->shipping_status?->value,
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_discount' => $this->coupon_discount,
            'coupon_code' => $this->coupon_code,
            'tax_total' => $this->tax_total,
            'shipping_total' => $this->shipping_total,
            'grand_total' => $this->grand_total,
            'payable_total' => $this->payable_total,
            'gift_card_total' => $this->gift_card_total,
            'wallet_total' => $this->wallet_total,
            'external_payment_due' => $this->external_payment_due,
            'currency_id' => $this->currency_id,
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
            'notes' => $this->whenLoaded('notes'),
            // Set by OrderController via the lazily-resolved
            // Invoice\App\Contracts\InvoiceLookupInterface — not an Eloquent
            // relation (Order does not depend on Invoice's models). Null
            // when no invoice exists yet or the Invoice module is disabled.
            'invoice' => $this->invoice_summary ?? null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
