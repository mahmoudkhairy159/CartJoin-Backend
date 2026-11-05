<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Admin\InventoryBalance;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryBalanceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'variant_id' => $this->variant_id,
            'location_id' => $this->location_id,
            // Readable labels for the admin list — the FE has no variant or
            // location list feature to resolve the bare ids against.
            'variant_label' => $this->whenLoaded('variant', fn () => $this->variant ? [
                'id' => $this->variant->id,
                'sku' => $this->variant->sku,
                'product_name' => $this->variant->product?->name,
            ] : null),
            'location_label' => $this->whenLoaded('location', fn () => $this->location ? [
                'id' => $this->location->id,
                'code' => $this->location->code,
                'name' => $this->location->name,
            ] : null),
            'on_hand' => $this->on_hand,
            'reserved' => $this->reserved,
            'available' => $this->available,
            'low_stock_threshold' => $this->low_stock_threshold,
            'is_low_stock' => $this->low_stock_threshold !== null && $this->available <= $this->low_stock_threshold,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
