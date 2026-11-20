<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\User\Product;

use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\Models\ProductVariant;

/**
 * Storefront-facing product view. Exposes only customer-safe fields;
 * never leaks tenant_id, vendor_id internals, moderation status, or
 * cost_price. Price is always the server-resolved variant price.
 */
class ProductResource extends ProductCardResource
{
    public function toArray($request): array
    {
        return parent::toArray($request) + [
            'description' => $this->description,
            'short_description' => $this->short_description,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'is_featured' => (bool) $this->is_featured,
            'published_at' => $this->published_at?->toIso8601String(),

            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ] : null),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
            ])),
        ];
    }

    protected function variant(ProductVariant $variant, CatalogCurrency $currency): array
    {
        $image = $variant->relationLoaded('image') ? $variant->image : null;

        return parent::variant($variant, $currency) + [
            'name' => $variant->name,
            'image_url' => $image?->url,
            'image_variants' => $image?->imageVariantUrls() ?? [],
            'attribute_values' => $variant->relationLoaded('attributeValues') ? $variant->attributeValues->map(fn ($value) => [
                'id' => $value->id,
                'label' => $value->label,
                'value' => $value->value,
                'color_hex' => $value->color_hex,
            ]) : null,
        ];
    }
}
