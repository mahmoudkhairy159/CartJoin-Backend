<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

final class OrderListResource extends JsonResource
{
    public function toArray($request): array
    {
        $vendorView = array_key_exists('vendor_total', $this->resource->getAttributes());

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->when(! $vendorView, $this->user_id),
            'vendor_id' => $this->vendor_id,
            'order_number' => $this->order_number,
            'invoice_id' => $this->resource->relationLoaded('invoice') ? $this->invoice?->id : $this->invoice_id,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->invoice_number),
            'status' => $this->status?->value,
            'payment_status' => $this->payment_status?->value,
            'shipping_status' => $this->shipping_status?->value,
            'grand_total' => $this->grand_total,
            'placed_at' => $this->placed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency?->only(['id', 'name', 'code', 'symbol'])),
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant?->only(['id', 'name'])),
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor?->only(['id', 'name'])),
            'user' => $this->when(! $vendorView, fn () => $this->user?->only(['id', 'name'])),
            'buyer_name' => $this->when($vendorView, fn () => $this->user?->name),
            'item_quantity' => $this->whenHas('item_quantity', fn () => (int) $this->item_quantity),
            'vendor_total' => $this->when($vendorView, fn () => bcadd((string) ($this->vendor_total ?? '0'), '0', 2)),
        ];
    }
}
