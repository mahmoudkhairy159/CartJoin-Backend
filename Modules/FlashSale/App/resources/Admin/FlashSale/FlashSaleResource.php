<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\resources\Admin\FlashSale;

use Illuminate\Http\Resources\Json\JsonResource;

class FlashSaleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'image_url' => $this->image_url,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'tenant' => $this->whenLoaded('tenant'),
            'products_count' => $this->whenCounted('products'),
            'translations' => $this->getTranslationsArray(),
        ];
    }
}
