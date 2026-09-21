<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Vendor\InventoryAdjustment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\App\resources\Shared\InventoryAdjustmentItemResource;

/**
 * Vendor-facing adjustment. Mirrors the Tenant resource minus `tenant_id`
 * (the vendor surface is already single-workspace via X-Tenant-ID, and no
 * other vendor resource in this module echoes the tenant back).
 *
 * `items` is expected to arrive constrained to this vendor's own variants —
 * a tenant-authored adjustment may span several vendors and must never leak
 * another vendor's quantities through this surface.
 */
class InventoryAdjustmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'location_id' => $this->location_id,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            'items' => InventoryAdjustmentItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
