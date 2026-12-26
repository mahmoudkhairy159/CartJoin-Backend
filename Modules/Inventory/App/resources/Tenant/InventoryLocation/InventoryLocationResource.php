<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Tenant\InventoryLocation;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryLocationResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'translations' => $this->getTranslationsArray(),
            'type' => [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ],
            'tenant_branch_id' => $this->tenant_branch_id,
            'branch_name' => $this->whenLoaded('branch', fn () => $this->branch?->name),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
