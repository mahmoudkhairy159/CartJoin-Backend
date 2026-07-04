<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\resources\User\Wishlist;

use Illuminate\Http\Resources\Json\JsonResource;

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
                        'is_active' => (bool) $this->variant->product->is_active,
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
