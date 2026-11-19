<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\resources\Tenant\FlashSaleProduct;

use Illuminate\Http\Resources\Json\JsonResource;

class FlashSaleProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'flash_sale_id' => $this->flash_sale_id,
            'tenant_id' => $this->tenant_id,
            'variant_id' => $this->variant_id,
            'variant_sku' => $this->whenLoaded('variant', fn () => $this->variant?->sku),
            'product_id' => $this->whenLoaded('variant', fn () => $this->variant?->product?->id),
            'product_name' => $this->whenLoaded('variant', fn () => $this->variant?->product?->name),
            'sale_price' => $this->sale_price,
            'stock_limit' => $this->stock_limit,
            'per_buyer_limit' => $this->per_buyer_limit,
            'archived_at' => $this->archived_at,
            'vendor_proposal_id' => $this->vendor_proposal_id,
            'sold_count' => $this->sold_count,
            'held_count' => (int) $this->held_count,
            'remaining_stock' => $this->stock_limit !== null
                ? max(0, $this->stock_limit - $this->sold_count - (int) $this->held_count)
                : null,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
