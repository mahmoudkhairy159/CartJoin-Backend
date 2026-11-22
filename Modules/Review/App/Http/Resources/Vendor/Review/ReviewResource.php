<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Vendor\Review;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Http\Resources\User\Review\PublicReviewImageResource;
use Modules\Review\App\Http\Resources\User\Review\ReviewResponseResource;
use Modules\Review\App\Models\ReviewResponse;

class ReviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'is_verified_purchase' => (bool) $this->is_verified_purchase,
            'helpful_count' => (int) $this->helpful_count,
            'images' => $this->whenLoaded('images', fn () => PublicReviewImageResource::collection(
                $this->status === ReviewStatus::APPROVED ? $this->images : collect(),
            )),
            'responses' => ReviewResponseResource::collection($this->whenLoaded('responses')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            // Names the row instead of a bare product_id. Astrotomic-
            // translatable — resolved through the accessor, never a column
            // projection.
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'sku' => $this->product->sku,
                'slug' => $this->product->slug,
            ] : null),
            // "Replied / awaiting reply" — the vendor's entire job on this
            // screen — decided server-side so the list renders a chip without
            // counting `responses` client-side.
            //
            // A VENDOR reply specifically: a review may also carry a tenant
            // store-reply, which is not this vendor's outstanding work. Same
            // definition the one-reply-per-vendor guard uses, single-sourced
            // on ReviewResponse.
            'has_vendor_response' => $this->whenLoaded(
                'responses',
                fn (): bool => $this->responses->contains(
                    fn ($response): bool => $response->replier_type === ReviewResponse::VENDOR_REPLIER_TYPE,
                ),
            ),
        ];
    }
}
