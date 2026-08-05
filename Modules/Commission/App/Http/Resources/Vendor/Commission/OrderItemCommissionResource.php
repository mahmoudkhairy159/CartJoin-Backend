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
            'order_item_id' => $this->order_item_id,
            'vendor_id' => $this->vendor_id,
            'currency_id' => $this->currency_id,
            'gross_amount' => (string) $this->gross_amount,
            'commission_base_amount' => (string) $this->commission_base_amount,
            'commission_amount' => (string) $this->commission_amount,
            'commission_percentage' => $this->commission_percentage !== null ? (string) $this->commission_percentage : null,
            'commission_type' => $this->commission_type?->value,
            'commission_value' => (string) $this->commission_value,
            'resolution_source' => $this->resolution_source,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'settled_at' => $this->settled_at,
            'created_at' => $this->created_at,
            // Net commission after adjustments — computed at read time.
            'net_after_adjustments' => (string) $this->whenLoaded('adjustments', fn () => bcadd((string) $this->commission_amount, (string) $this->adjustments->sum('amount'), 2)),
        ];
    }
}
