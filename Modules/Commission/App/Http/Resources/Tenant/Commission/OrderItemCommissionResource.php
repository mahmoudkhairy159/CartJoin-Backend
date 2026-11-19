<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\Commission;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemCommissionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            // Readable order reference — emitted only when the serving
            // controller eager-loads `order` (the admin surface does).
            'order_number' => $this->whenLoaded('order', fn () => $this->order?->order_number),
            'order_item_id' => $this->order_item_id,
            'product_id' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_id),
            // Checkout-snapshot labels from `order_items` — only when
            // `orderItem` is eager-loaded (admin surface). Otherwise the
            // admin UI degrades to the plain `#order_item_id`.
            'product_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_name),
            'variant_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->variant_name),
            'sku' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->sku),
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            // Selected column from the tenant CommissionController's
            // tenant-scoped subquery, not a relation — so no whenLoaded().
            // Null when this tenant has no `tenant_vendors` row for the vendor
            // (possible on historical rows); the dashboard degrades to plain
            // text.
            'tenant_vendor_id' => $this->tenant_vendor_id,
            'currency_id' => $this->currency_id,
            // Display-only — emitted only when the serving controller
            // eager-loaded `currency` (the admin surface does).
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'gross_amount' => (string) $this->gross_amount,
            'commission_base_amount' => (string) $this->commission_base_amount,
            'commission_amount' => (string) $this->commission_amount,
            'commission_percentage' => $this->commission_percentage !== null ? (string) $this->commission_percentage : null,
            'commission_type' => $this->commission_type?->value,
            'commission_value' => (string) $this->commission_value,
            'commission_rule_id' => $this->commission_rule_id,
            'commission_rule_label' => $this->whenLoaded('rule', fn () => $this->rule?->type?->label()),
            'resolution_source' => $this->resolution_source,
            'resolution_trace' => $this->resolution_trace,
            'rate_snapshot' => $this->resource->rateSnapshot(),
            'base_components' => $this->base_components,
            'coupon_funding_review_required' => $this->base_components['coupon_funding_review_required'] ?? false,
            'coupon_funding_verified_at' => ($this->base_components['coupon_funding_review_required'] ?? false)
                ? $this->funding_recorded_at : null,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'settled_at' => $this->settled_at,
            'created_at' => $this->created_at,
        ];
    }
}
