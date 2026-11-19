<?php

declare(strict_types=1);

namespace Modules\Cart\App\resources\User\Cart;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\App\Enums\ProductStatus;

class CartItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'quantity' => (int) $this->quantity,
            'unit_price' => (string) $this->unit_price,
            'unit_discount' => (string) $this->unit_discount,
            'tax_amount' => (string) $this->tax_amount,
            'line_total' => (string) $this->line_total,
            'flash_sale' => $this->flash_sale_offer,
            'is_available' => $this->isAvailable(),
            'issues' => $this->issues(),
            'sku' => $this->whenLoaded('variant', fn () => $this->variant->sku),
            // Storefront card contract: the product identity block the FE
            // renders on every cart row (name/slug/vendor/image). NOTE:
            // `whenLoaded('variant.product')` never resolves — whenLoaded
            // only sees direct relations — so the block must check
            // relationLoaded('product') on the loaded variant itself.
            'product' => $this->whenLoaded('variant', function () {
                if (! $this->variant->relationLoaded('product')) {
                    return null;
                }

                $product = $this->variant->product;
                $translation = $product->translations->firstWhere('locale', app()->getLocale())
                    ?? $product->translations->first();

                return [
                    'id' => $product->id,
                    'name' => $translation?->name,
                    'slug' => $translation?->slug,
                    'is_active' => $product->status === ProductStatus::ACTIVE,
                    'image_url' => $product->image_url,
                    'vendor' => $product->relationLoaded('vendor') ? [
                        'id' => $product->vendor?->id,
                        'name' => $product->vendor?->name,
                        'slug' => $product->vendor?->slug,
                    ] : null,
                ];
            }),
            'image' => $this->whenLoaded('variant', fn () => $this->variant->relationLoaded('image') ? $this->variant->image?->url : null),
            'variant' => $this->whenLoaded('variant', function () {
                return [
                    'id' => $this->variant->id,
                    'sku' => $this->variant->sku,
                    'price' => (string) $this->variant->price,
                    'is_active' => (bool) $this->variant->is_active,
                ];
            }),
        ];
    }
}
