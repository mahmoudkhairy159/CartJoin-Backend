<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\CommissionRule;

use Illuminate\Http\Resources\Json\JsonResource;

class CommissionRuleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'product_id' => $this->product_id,
            'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'category_name' => $this->whenLoaded('category', fn () => $this->category?->name),
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            'tenant_vendor_id' => $this->when(
                $this->relationLoaded('vendor') && $this->vendor?->relationLoaded('tenantVendors'),
                fn () => $this->vendor->tenantVendors->first()?->id,
            ),
            'category_id' => $this->category_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'value' => (string) $this->value,
            'priority' => $this->priority,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
