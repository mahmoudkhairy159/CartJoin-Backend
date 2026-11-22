<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;

class ReviewImageResource extends JsonResource
{
    public function toArray($request): array
    {
        $variants = $this->resource->variantUrls();

        return [
            'id' => $this->id,
            'url' => $variants[0]['url'] ?? null,
            'variants' => $variants,
            'media_status' => $this->media_status?->label(),
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at,
        ];
    }
}
