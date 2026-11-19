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
            'phase' => $this->public_phase,
            'currency' => $this->public_currency,
            'server_time' => $this->public_server_time,
            'products' => $this->public_products,
            'products_pagination' => $this->public_products_pagination,
        ];
    }
}
