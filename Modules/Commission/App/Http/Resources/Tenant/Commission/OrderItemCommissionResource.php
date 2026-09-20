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
            'order_item_id' => $this->order_item_id,
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            // Selected column from the tenant CommissionController's
            // tenant-scoped subquery, not a relation — so no whenLoaded().
            // Null when this tenant has no `tenant_vendors` row for the vendor
            // (possible on historical rows); the dashboard degrades to plain
            // text.
            'tenant_vendor_id' => $this->tenant_vendor_id,
            'currency_id' => $this->currency_id,
            'gross_amount' => (string) $this->gross_amount,
            'commission_base_amount' => (string) $this->commission_base_amount,
            'commission_amount' => (string) $this->commission_amount,
            'commission_percentage' => $this->commission_percentage !== null ? (string) $this->commission_percentage : null,
            'commission_type' => $this->commission_type?->value,
            'commission_value' => (string) $this->commission_value,
            'commission_rule_id' => $this->commission_rule_id,
            'resolution_source' => $this->resolution_source,
            'resolution_trace' => $this->resolution_trace,
            'base_components' => $this->base_components,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'settled_at' => $this->settled_at,
            'created_at' => $this->created_at,
        ];
    }
}
