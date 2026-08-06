<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;

class RatingSummaryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'product_id' => (int) $this->resource['product_id'],
            'tenant_id' => (int) $this->resource['tenant_id'],
            'avg_rating' => (float) $this->resource['avg_rating'],
            'review_count' => (int) $this->resource['review_count'],
            'distribution' => [
                '1' => (int) $this->resource['rating_1_count'],
                '2' => (int) $this->resource['rating_2_count'],
                '3' => (int) $this->resource['rating_3_count'],
                '4' => (int) $this->resource['rating_4_count'],
                '5' => (int) $this->resource['rating_5_count'],
            ],
        ];
    }
}
