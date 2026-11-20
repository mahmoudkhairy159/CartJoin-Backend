<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Admin\Order;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentResource;

class OrderResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'is_guest_checkout' => (bool) $this->is_guest_checkout,
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ] : null),
            'user_id' => $this->user_id,
            'vendor_id' => $this->vendor_id,
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor ? [
                'id' => $this->vendor->id,
                'name' => $this->vendor->name,
                'slug' => $this->vendor->slug,
            ] : null),
            'order_number' => $this->order_number,
            'can_cancel' => app(OrderServiceInterface::class)->mayCancel($this->resource, Auth::guard('admin-api')->user()),
            'status' => $this->status?->value,
            'wallet_settlement_attempts' => (int) $this->wallet_settlement_attempts,
            'wallet_settlement_retry_at' => $this->wallet_settlement_retry_at,
            'wallet_settlement_error' => $this->wallet_settlement_error,
            'wallet_settlement_blocked_at' => $this->wallet_settlement_blocked_at,
            'settlement_review_at' => $this->settlement_review_at,
            'status_label' => $this->status?->label(),
            'payment_status' => $this->payment_status?->value,
            'payment_status_label' => $this->payment_status?->label(),
            'shipping_status' => $this->shipping_status?->value,
            'shipping_status_label' => $this->shipping_status?->label(),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'coupon_id' => $this->coupon_id,
            'coupon_discount' => $this->coupon_discount,
            'coupon_shipping_discount' => $this->coupon_shipping_discount,
            'coupon_code' => $this->coupon_code,
            'tax_total' => $this->tax_total,
            'shipping_total' => $this->shipping_total,
            'shipping_charges' => $this->shippingCharges(),
            'grand_total' => $this->grand_total,
            'payable_total' => $this->payable_total,
            'gift_card_total' => $this->gift_card_total,
            'is_gift_card_purchase' => (bool) $this->is_gift_card_purchase,
            'wallet_total' => $this->wallet_total,
            'external_payment_due' => $this->external_payment_due,
            'refunded_total' => $this->refunded_total,
            'paid_at' => $this->paid_at,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'placed_at' => $this->placed_at,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'email' => $this->user?->guest_email ?? $this->user?->email,
                'phone' => $this->user?->guest_phone ?? $this->user?->phone,
            ]),
            'items' => $this->whenLoaded('items', fn () => OrderItemResource::collection($this->items)),
            'addresses' => $this->whenLoaded('addresses', fn () => OrderAddressResource::collection($this->addresses)),
            'status_history' => $this->whenLoaded('statusHistory'),
            // The legacy `orders.notes` string column shadows the `notes()`
            // hasMany — `$this->notes` resolves to the column even when the
            // relation is eager-loaded, which serialized a bare string and
            // broke the admin notes tab (it iterated the string char-by-char).
            // Read the loaded relation directly, mirroring the Tenant resource.
            'notes' => $this->when(
                $this->resource->relationLoaded('notes'),
                fn () => $this->resource->getRelation('notes'),
            ),
            'legacy_note' => $this->when(
                $this->resource->relationLoaded('notes'),
                fn () => $this->resource->getAttribute('notes'),
            ),
            // Embedded money trail (show endpoint eager-loads it). Reuses the
            // Payment module's admin projection so both surfaces agree on the
            // shape; proof_path stays hidden and only has_proof is exposed.
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)),
            // 079-multi-vendor-checkout: orders.invoice_id is now a real FK
            // (Order::invoice() BelongsTo) — no more lazy cross-module
            // lookup needed.
            'invoice_id' => $this->invoice_id,
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->invoice_number),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
