<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\resources\User\Wishlist;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\App\Enums\ProductStatus;

class WishlistItemResource extends JsonResource
{
    public function toArray($request): array
    {
        // `variant.product` is a nested load — whenLoaded() only sees direct
        // relations, so nested readiness is checked on the parent model.
        $variant = $this->relationLoaded('variant') ? $this->variant : null;
        $loadedProduct = $variant?->relationLoaded('product') ? $variant->product : null;
        $productLoaded = $loadedProduct !== null;
        $imageLoaded = $variant?->relationLoaded('image') ?? false;

        $product = null;
        if ($productLoaded) {
            $loaded = $loadedProduct;

            $product = [
                'id' => $loaded->id,
                'name' => $loaded->name,
                'slug' => $loaded->slug,
                // `products` has no `is_active` column — activeness is the
                // ProductStatus enum on `products.status`.
                'is_active' => $loaded->status === ProductStatus::ACTIVE,
                'image_url' => $loaded->image_url,
                'vendor' => $loaded->vendor ? [
                    'id' => $loaded->vendor->id,
                    'name' => $loaded->vendor->name,
                ] : null,
            ];
        }

        // Snapshot image as a plain url string (variant image wins over the
        // product's primary shot).
        $image = null;
        if ($imageLoaded) {
            $image = $this->variant->image?->url ?? ($productLoaded ? $this->variant->product->image_url : null);
        }

        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'added_at' => $this->added_at,
            'is_available' => $this->isAvailable(),
            // Top-level product summary — the storefront card adapter
            // (`wishlistItemToProduct`) reads item.product.{id,name,slug,vendor}.
            'product' => $product,
            'image' => $image,
            'variant' => $this->whenLoaded('variant', function () use ($productLoaded, $imageLoaded) {
                return [
                    'id' => $this->variant->id,
                    'sku' => $this->variant->sku,
                    'price' => $this->variant->price,
                    'is_active' => (bool) $this->variant->is_active,
                    'product' => $productLoaded ? [
                        'id' => $this->variant->product->id,
                        // `products` has no `is_active` column — activeness is the
                        // ProductStatus enum on `products.status`.
                        'is_active' => $this->variant->product->status === ProductStatus::ACTIVE,
                    ] : null,
                    'image' => $imageLoaded ? [
                        'id' => $this->variant->image?->id,
                        'url' => $this->variant->image?->url,
                    ] : null,
                ];
            }),
        ];
    }
}
