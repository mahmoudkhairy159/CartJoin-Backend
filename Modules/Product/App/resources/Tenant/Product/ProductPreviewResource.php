<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\Tenant\Product;

use Illuminate\Http\Resources\Json\JsonResource;

final class ProductPreviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'image_url' => $this->image_url,
        ];
    }
}
