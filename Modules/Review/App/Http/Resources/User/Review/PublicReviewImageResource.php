<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;

final class PublicReviewImageResource extends JsonResource
{
    public function toArray($request): array
    {
        $variants = $this->resource->variantUrls(public: true);

        return [
            'id' => $this->id,
            'url' => $variants[0]['url'] ?? null,
            'variants' => $variants,
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at,
        ];
    }
}
