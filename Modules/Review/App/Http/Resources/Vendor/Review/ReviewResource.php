<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\Vendor\Review;

use Modules\Review\App\Http\Resources\User\Review\ReviewResource as StorefrontReviewResource;
use Modules\Review\App\Models\ReviewResponse;

/**
 * Vendor-portal review view.
 *
 * **Why a separate class.** The vendor controllers used to reuse the
 * storefront `Resources\User\Review\ReviewResource` directly, so any field the
 * vendor portal needed would also have changed the public storefront payload.
 * Every other module on this guard (Commission, OrderReturn, Refund, Shipping)
 * already keeps a `Resources/Vendor/**` namespace; this brings Review in line
 * with that convention and leaves the storefront resource untouched.
 *
 * **Strict superset.** It extends the storefront resource rather than
 * re-declaring the shape, so every existing key keeps its exact value and
 * position and only new keys are added — the vendor endpoints' envelope is
 * additive, never rewritten.
 */
class ReviewResource extends StorefrontReviewResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + [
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
