<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Vendor\Review;

use Modules\Review\App\Http\Resources\User\Review\ProductQuestionResource as StorefrontProductQuestionResource;

/**
 * Vendor-portal Q&A view. Same rationale as the sibling ReviewResource: a
 * Vendor-namespaced subclass so the vendor portal can grow fields without
 * touching the storefront payload, and a strict superset of the storefront
 * shape so no existing key changes.
 */
class ProductQuestionResource extends StorefrontProductQuestionResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + [
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'sku' => $this->product->sku,
                'slug' => $this->product->slug,
            ] : null),
            // "Answered / awaiting answer", decided server-side.
            //
            // Unlike a review reply this is NOT restricted by responder type:
            // a question the tenant answered "as the store" is answered as far
            // as the vendor's outstanding work goes, and each answer's
            // `is_official` already records who said it.
            'has_answer' => $this->whenLoaded(
                'answers',
                fn (): bool => $this->answers->isNotEmpty(),
            ),
        ];
    }
}
