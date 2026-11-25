<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceListItem;

use Illuminate\Http\Resources\Json\JsonResource;

class PriceListItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'price_list_id' => $this->price_list_id,
            'variant_id' => $this->variant_id,
            'product_id' => $this->product_id,
            'product_name' => $this->product_name,
            'variant_name' => $this->variant_name,
            'variant_sku' => $this->variant_sku,
            'price' => $this->price,
            'min_quantity' => $this->min_quantity ?? 1,
        ];
    }
}
