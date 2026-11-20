<?php

declare(strict_types=1);

namespace Modules\Product\App\resources\User\Product;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\Models\ProductVariant;

class ProductCardResource extends JsonResource
{
    public function toArray($request): array
    {
        $currency = $request->attributes->get('catalog_display_currency');
        if (! $currency instanceof CatalogCurrency) {
            $currency = CatalogCurrency::resolve($request->integer('currency_id'));
            $request->attributes->set('catalog_display_currency', $currency);
        }

        $priced = $this->resource->relationLoaded('variants')
            ? $this->variants->where('is_active')->where('price', '>', 0)
            : collect();

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'currency' => $currency->code,
            'slug' => $this->slug,
            'name' => $this->name,
            'image_url' => $this->image_url,
            'image_variants' => $this->imageVariantUrls(),
            'price_range' => [
                'min' => $currency->price($priced->min('price')),
                'max' => $currency->price($priced->max('price')),
            ],
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($image) => [
                'id' => $image->id,
                'url' => $image->url,
                'image_variants' => $image->imageVariantUrls(),
                'alt_text' => $image->alt_text,
                'is_primary' => (bool) $image->is_primary,
            ])),
            'variants' => $this->whenLoaded('variants', fn () => $this->variants
                ->where('is_active')->values()->map(fn ($variant) => $this->variant($variant, $currency))),
        ];
    }

    protected function variant(ProductVariant $variant, CatalogCurrency $currency): array
    {
        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'price' => $currency->price($variant->price),
            'compare_at_price' => $currency->price($variant->compare_at_price),
        ];
    }
}
