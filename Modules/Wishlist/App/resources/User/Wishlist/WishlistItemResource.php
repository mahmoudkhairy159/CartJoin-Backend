<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\resources\User\Wishlist;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\App\Enums\ProductStatus;

class WishlistItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'added_at' => $this->added_at,
            'is_available' => $this->isAvailable(),
            'variant' => $this->whenLoaded('variant', function () {
                return [
                    'id' => $this->variant->id,
                    'sku' => $this->variant->sku,
                    'price' => $this->variant->price,
                    'is_active' => (bool) $this->variant->is_active,
                    'product' => $this->whenLoaded('variant.product', fn () => [
                        'id' => $this->variant->product->id,
                        // `products` has no `is_active` column — activeness is the
                        // ProductStatus enum on `products.status`.
                        'is_active' => $this->variant->product->status === ProductStatus::ACTIVE,
                    ]),
                    'image' => $this->whenLoaded('variant.image', fn () => [
                        'id' => $this->variant->image?->id,
                        'url' => $this->variant->image?->url,
                    ]),
                ];
            }),
        ];
    }
}
