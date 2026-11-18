<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\User\Product;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Storefront-facing product view. Exposes only customer-safe fields;
 * never leaks tenant_id, vendor_id internals, moderation status, or
 * cost_price. Price is always the server-resolved variant price.
 */
class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        // Min/max regular price across active variants with a price > 0.
        $currency = $request->attributes->get('catalog_display_currency');
        if (! $currency instanceof \Modules\Currency\App\Support\CatalogCurrency) {
            $currency = \Modules\Currency\App\Support\CatalogCurrency::resolve($request->integer('currency_id'));
            $request->attributes->set('catalog_display_currency', $currency);
        }
        $priced = $this->resource->relationLoaded('variants') ? $this->variants->where('is_active')->where('price', '>', 0) : collect();
        $minPrice = $priced && $priced->isNotEmpty() ? $currency->price($priced->min('price')) : null;
        $maxPrice = $priced && $priced->isNotEmpty() ? $currency->price($priced->max('price')) : null;

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'currency' => $currency->code,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'short_description' => $this->short_description,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'image_url' => $this->image_url,
            'is_featured' => (bool) $this->is_featured,
            'price_range' => [
                'min' => $minPrice,
                'max' => $maxPrice,
            ],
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
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => $i->url,
                'alt_text' => $i->alt_text,
                'is_primary' => (bool) $i->is_primary,
            ])),
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->where('is_active')->values()->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->name,
                'price' => $currency->price($v->price),
                'compare_at_price' => $currency->price($v->compare_at_price),
                // `$v` is an Eloquent model, not a JsonResource: `whenLoaded()`
                // exists only on resources, so calling it here threw
                // "undefined method ProductVariant::whenLoaded()" and turned
                // every storefront product listing into a 500.
                'image_url' => $v->relationLoaded('image') ? $v->image?->url : null,
                'attribute_values' => $v->relationLoaded('attributeValues') ? $v->attributeValues->map(fn ($av) => [
                    'id' => $av->id,
                    'label' => $av->label,
                    'value' => $av->value,
                    'color_hex' => $av->color_hex,
                ]) : null,
            ])),
        ];
    }
}
