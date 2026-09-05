<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Vendor\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Vendor PII-redacted resource.
     * Exposes only buyer name + shipping address — NEVER email or phone.
     * This is a structural omission, not a conditional redaction.
     *
     * Line-item redaction is NOT performed here: `items` is serialized as
     * loaded, and the vendor-scoped constraint is applied upstream by
     * `OrderService::findOneForVendor()` / the `vendorId` list filter, which
     * eager-load `items` already restricted to `vendor_id = <caller>`.
     * Keeping the constraint in the query (rather than filtering here) means
     * a sibling vendor's lines are never fetched into memory at all — and it
     * mirrors `InvoiceRepository::vendorScopedItemsRelation()`. Any new
     * vendor-facing read MUST load items through one of those paths.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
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
            // Already vendor-scoped by the loading query — see the class docblock.
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection($this->items)),
            'status_history' => $this->whenLoaded('statusHistory'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
