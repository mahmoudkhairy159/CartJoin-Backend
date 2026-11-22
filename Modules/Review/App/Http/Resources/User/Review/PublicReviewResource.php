<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Review\App\Models\ReviewResponse;

final class PublicReviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'is_verified_purchase' => (bool) $this->is_verified_purchase,
            'helpful_count' => (int) $this->helpful_count,
            'images' => PublicReviewImageResource::collection($this->whenLoaded('images')),
            'responses' => $this->whenLoaded('responses', fn () => $this->responses
                ->map(fn ($reply) => [
                    'id' => $reply->id,
                    'kind' => $reply->replier_type === ReviewResponse::VENDOR_REPLIER_TYPE ? 'seller' : 'store',
                    'body' => $reply->body,
                    'created_at' => $reply->created_at,
                ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
