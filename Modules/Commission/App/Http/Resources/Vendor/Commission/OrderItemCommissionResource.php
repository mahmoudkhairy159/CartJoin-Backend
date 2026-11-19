<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Vendor\Commission;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-facing commission resource. resolution_trace is intentionally
 * ABSENT — it can disclose other vendors' rule configuration. Only
 * resolution_source is surfaced.
 */
class OrderItemCommissionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            // Readable order label, matching the Vendor ShipmentResource embed
            // shape ({id, order_number}) so every vendor surface agrees.
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
            ] : null),
            'order_item_id' => $this->order_item_id,
            // The immutable checkout snapshot on `order_items`, so a commission
            // row names the product that earned it instead of "#4711". Safe on
            // this guard: the row's own `vendor_id` already scopes it, so the
            // hop can only reach a line this vendor sold.
            'product_id' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_id),
            'product_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_name),
            'variant_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->variant_name),
            'sku' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->sku),
            'vendor_id' => $this->vendor_id,
            'currency_id' => $this->currency_id,
            // Lets the money on this row render as "1,234.50 EGP" rather than a
            // bare number. Same shape as Order/Refund's embed.
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'gross_amount' => (string) $this->gross_amount,
            'commission_base_amount' => (string) $this->commission_base_amount,
            'commission_amount' => (string) $this->commission_amount,
            'commission_percentage' => $this->commission_percentage !== null ? (string) $this->commission_percentage : null,
            'commission_type' => $this->commission_type?->value,
            'commission_value' => (string) $this->commission_value,
            'resolution_source' => $this->resolution_source,
            'rate_snapshot' => $this->resource->rateSnapshot(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'tenant_coupon_funding' => $this->base_components['tenant_coupon_funding'] ?? null,
            'tenant_price_list_funding' => $this->base_components['tenant_price_list_funding'] ?? null,
            'coupon_funding_review_required' => $this->base_components['coupon_funding_review_required'] ?? false,
            'settled_at' => $this->settled_at,
            'created_at' => $this->created_at,
            // Assessed fee after proven automatic reversals; signed vendor corrections are a separate unit.
            'net_after_adjustments' => $this->fee_summary['net_after_adjustments'] ?? null,
            'manual_vendor_adjustments' => $this->fee_summary['manual_vendor_adjustments'] ?? '0.00',
            'fee_summary_complete' => $this->fee_summary['complete'] ?? false,
        ];
    }
}
