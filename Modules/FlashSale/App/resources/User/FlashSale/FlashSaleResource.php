<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\resources\User\FlashSale;

use Illuminate\Http\Resources\Json\JsonResource;

class FlashSaleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'image_url' => $this->image_url,
            'products' => $this->whenLoaded('products', function () {
                return $this->products->map(fn ($p) => [
                    'variant_id' => $p->variant_id,
                    'sale_price' => $p->sale_price,
                    'stock_limit' => $p->stock_limit,
                    'remaining_stock' => $p->stock_limit !== null
                        ? max(0, $p->stock_limit - $p->sold_count)
                        : null,
                ]);
            }),
        ];
    }
}
