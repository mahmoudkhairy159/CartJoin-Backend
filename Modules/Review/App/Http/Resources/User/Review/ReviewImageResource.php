<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Core\App\Services\ResponsiveImageService;

class ReviewImageResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'path' => $this->path,
            'url' => $this->resource->getFileUrl($this->path),
            'variants' => ResponsiveImageService::urls($this->image_variants ?? [], $this->resource->getFileUrl(...)),
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at,
        ];
    }
}
