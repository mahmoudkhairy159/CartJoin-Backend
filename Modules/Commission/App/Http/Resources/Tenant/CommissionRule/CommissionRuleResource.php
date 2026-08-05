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
