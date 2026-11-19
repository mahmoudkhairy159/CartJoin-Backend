<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceListItem;

use Illuminate\Http\Resources\Json\JsonResource;

class PriceListTierResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'product_id' => $this->product_id,
            'variant_name' => $this->variant_name,
            'variant_sku' => $this->variant_sku,
            'min_quantity' => $this->min_quantity,
            'price' => $this->price,
        ];
    }
}
